#!/usr/bin/env bash
# Instala/atualiza o Harmonisys: Estética & Saúde em produção (servidor Ubuntu). Uso, a partir da pasta do projeto:
#   ./deploy.sh                 # git pull + imagens + dependências + front + migrate + reinício
#   ./deploy.sh --sem-pull      # não faz git pull (código já copiado/atualizado)
#   ./deploy.sh --primeira-vez  # igual ao padrão, e ainda roda o seed (planos e administrador do backoffice)
#   ./deploy.sh --sem-front     # pula o build do front (use se public/build já veio pronto)
#
# Importante: o código e o vendor/ vêm da PASTA do servidor (volume .:/app), não da imagem.
# Por isso o composer install abaixo é obrigatório: sem ele, mudanças no composer.lock
# (inclusive correções de segurança) NÃO chegam ao servidor só com git pull + up --build.
# O .env fica só no servidor (cp .env.production.example .env) e nunca vai para o Git.
set -euo pipefail

cd "$(dirname "$0")"
DC="docker compose -f docker-compose.yml -f docker-compose.prod.yml --env-file .env"
SEM_PULL=0
SEM_FRONT=0
PRIMEIRA_VEZ=0
for arg in "$@"; do
    case "$arg" in
        --sem-pull) SEM_PULL=1 ;;
        --sem-front) SEM_FRONT=1 ;;
        --primeira-vez) PRIMEIRA_VEZ=1 ;;
        *) echo "Opção desconhecida: $arg" >&2; exit 2 ;;
    esac
done

passo() { printf '\n\033[1;36m==> %s\033[0m\n' "$1"; }
falha() { printf '\n\033[1;31mERRO: %s\033[0m\n' "$1" >&2; exit 1; }
valor() { grep -E "^$1=" .env | head -n1 | cut -d= -f2- | tr -d '"' || true; }

passo "Conferindo o .env"
[ -f .env ] || falha "Não existe .env. Rode: cp .env.production.example .env  e preencha (veja docs/DEPLOY-HGTECH.md)."
for chave in DOMINIO APP_URL DB_PASSWORD DB_ADMIN_PASSWORD REDIS_PASSWORD; do
    [ -n "$(valor "$chave")" ] || falha "$chave está vazio no .env."
done
APP_PORT="$(valor APP_PORT)"; APP_PORT="${APP_PORT:-8100}"
[ -n "$(valor COFRE_CHAVE_PUBLICA)" ] || falha "COFRE_CHAVE_PUBLICA está vazio no .env (veja docs/PRODUCAO.md, cofre das clínicas)."
ARQUIVO_COFRE="$(valor COFRE_CHAVE_PRIVADA_ARQUIVO)"; ARQUIVO_COFRE="${ARQUIVO_COFRE:-../es-segredos/cofre_privada}"
[ -f "$ARQUIVO_COFRE" ] || falha "A chave privada do cofre não está em $ARQUIVO_COFRE (veja docs/PRODUCAO.md)."
case "$(realpath "$ARQUIVO_COFRE")" in
    "$(pwd -P)"/*) falha "A chave privada do cofre está dentro da pasta do projeto. Mova para fora (a aplicação web enxerga o projeto)." ;;
esac
if [ "$(valor COMPOSE_PROFILES)" = "caddy" ]; then
    [ -f docker/caddy/Caddyfile ] || falha "docker/caddy/Caddyfile não existe (ou virou pasta). Copie o arquivo do projeto; se for pasta vazia: sudo rmdir docker/caddy/Caddyfile."
    echo "Atenção: COMPOSE_PROFILES=caddy sobe o Caddy nas portas 80/443. Se o servidor já tem Nginx/Caddy nelas, deixe COMPOSE_PROFILES vazio."
fi

if [ "$SEM_PULL" -eq 0 ]; then
    if [ -d .git ]; then
        passo "Atualizando o código (git pull)"
        git pull --ff-only
        # Recomeça já na versão nova do script, com as conferências dela.
        exec bash "$0" --sem-pull "$@"
    else
        echo "Pasta sem Git: pulando o git pull (copie o código novo antes, ou use --sem-pull para silenciar)."
    fi
fi

passo "Atualizando imagens e construindo (build --pull)"
$DC pull --ignore-buildable --quiet || echo "Aviso: não consegui baixar alguma imagem; sigo com as locais."
$DC build --pull

passo "Instalando dependências do PHP (composer install --no-dev)"
$DC run --rm --no-deps app composer install --no-dev --optimize-autoloader --no-interaction

if [ -z "$(valor APP_KEY)" ]; then
    falha "APP_KEY vazia no .env. Gere com: $DC run --rm --no-deps app php artisan key:generate --show   e cole no .env."
fi

if [ "$SEM_FRONT" -eq 0 ]; then
    passo "Gerando o front (Vite, em contêiner temporário do Node)"
    docker run --rm -v "$PWD":/app -w /app node:22-alpine sh -c "npm ci --no-audit --no-fund && npx vite build"
fi

passo "Subindo os serviços"
$DC up -d

passo "Aguardando o banco"
for i in $(seq 1 30); do
    if $DC exec -T postgres pg_isready -q -U "$(valor DB_ADMIN_USERNAME)"; then break; fi
    [ "$i" -eq 30 ] && falha "O PostgreSQL não ficou pronto em 1 minuto."
    sleep 2
done

passo "Aplicando migrations (como dono do banco) e permissões do es_app"
$DC exec -T app php artisan migrate --database=pgsql_admin --force
$DC exec -T app php artisan es:banco:preparar

if [ "$PRIMEIRA_VEZ" -eq 1 ]; then
    passo "Seed inicial (planos e administrador do backoffice)"
    $DC exec -T app php artisan db:seed --force
fi

passo "Limpando e recriando caches"
$DC exec -T app php artisan optimize:clear
$DC exec -T app php artisan config:cache
$DC exec -T app php artisan route:cache
$DC exec -T app php artisan view:cache

passo "Reiniciando app, worker e scheduler"
$DC exec -T app php artisan horizon:terminate || true
$DC restart app worker scheduler

passo "Aguardando o app responder em /up"
for i in $(seq 1 60); do
    if $DC exec -T app php -r 'exit(@file_get_contents("http://127.0.0.1:8000/up") === false ? 1 : 0);'; then
        echo "App no ar."
        break
    fi
    if [ "$i" -eq 60 ]; then
        echo "O app não respondeu em /up em 2 minutos. Últimas linhas do log:" >&2
        $DC logs --tail 40 app >&2
        exit 1
    fi
    sleep 2
done

passo "Conferindo as chaves do cofre no worker"
$DC exec -T worker php artisan es:cofre:conferir || falha "As chaves do cofre não formam um par (veja docs/PRODUCAO.md)."

passo "Situação dos serviços"
$DC ps

passo "Conferência de produção (inclui auditoria de CVE)"
$DC exec -T app php artisan es:producao:verificar || echo "Atenção: a conferência apontou problemas críticos (veja acima)."

echo
echo "Deploy concluído. Endereço: $(valor APP_URL)  (app local em http://127.0.0.1:${APP_PORT})"
echo "Lembrete mensal: npm audit na máquina de build e conferir imagens (docs/PRODUCAO.md, seção 9)."
