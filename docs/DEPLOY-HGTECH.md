# Roteiro de deploy — servidor HGTech

Endereço de produção: **https://dev.harmonisys.com.br** (domínio na Cloudflare, servidor da HGTech). Quem ainda usa o endereço antigo do DuckDNS: veja **Atualizando para a 0.35.0**, no fim.

Complementa o [PRODUCAO.md](PRODUCAO.md) (explica o porquê de cada item). Aqui está só o passo a passo, na ordem.

---

## 0. Antes de começar (5 minutos de conferência)

No servidor, veja **quem usa as portas 80, 443 e 8100**. O AcertFácil também roda aí e o `docker-compose.prod.yml` dele publica o app em `127.0.0.1:8000`, o que indica que **já existe um proxy** (Nginx, Caddy ou outro) cuidando do HTTPS:

```bash
sudo ss -ltnp | grep -E ':(80|443|8100)\b' || echo "portas livres"
```

| Resultado | Caminho |
|---|---|
| Nada em 80/443 (livres) | **Caminho A:** o Harmonisys sobe o próprio Caddy, que emite o certificado sozinho. |
| Já tem proxy em 80/443 | **Caminho B:** o proxy existente passa a atender também o domínio do Harmonisys, apontando para `127.0.0.1:8100`. **Não suba o Caddy do Harmonisys** (as portas colidiriam e o AcertFácil cairia). |

Anote qual caminho vale. Os passos 4 e 6 mudam conforme ele.

Também confira: Docker com Compose 2.24 ou mais novo (`docker compose version`), 4 GB de RAM livres e espaço em disco (o backup guarda 14 dias).

---

## 1. Domínio na Cloudflare

1. No painel da Cloudflare, domínio **harmonisys.com.br**, em *DNS*, crie o registro **A** com nome `dev` apontando para o **IP público** do servidor.
2. Deixe como **DNS only** (nuvem cinza) até o certificado do servidor ser emitido (passo 6). Depois ligue o **Proxied** (nuvem laranja).
3. Em *SSL/TLS*, use **Full (strict)** depois que o certificado existir. O modo *Flexible* causa redirecionamento sem fim.
4. Em *Turnstile*, crie o widget (modo *Managed*) com o hostname `harmonisys.com.br`, que já cobre o `dev`. Guarde a *Site Key* e a *Secret Key* para o `.env` (passo 4).

## 2. Firewall e rede

- Caminho A: libere **80** e **443** para a internet (a 80 é necessária para o certificado). Se há firewall do provedor ou roteador, faça o redirecionamento das duas portas para o servidor.
- Caminho B: nada novo, o proxy atual já tem 80/443.
- **Não** exponha 5432 (PostgreSQL), 6379 (Redis) nem 8100. O compose de produção já não publica banco e Redis, e a 8100 escuta só em `127.0.0.1`.

## 3. Levar o código para o servidor

Escolha uma opção. A pasta fica, por exemplo, em `/opt/es-estetica-saude`.

**Opção 1 — Git (recomendada, o `deploy.sh` faz o `git pull` sozinho).** Hoje a pasta do projeto não é um repositório. Na sua máquina:
```powershell
git init
git add .
git commit -m "Harmonisys - versão 0.9.0"
git remote add origin <URL do repositório privado>
git push -u origin main
```
No servidor: `git clone <URL> /opt/es-estetica-saude`. O `.gitignore` já deixa de fora `.env`, `vendor`, `node_modules` e `public/build`.

**Opção 2 — Copiar a pasta (sem Git).** Na sua máquina, sem `vendor`, `node_modules`, `.env` e `storage/logs`:
```powershell
tar --exclude=vendor --exclude=node_modules --exclude=.env --exclude=public/build --exclude=storage/logs -czf es.tgz -C D:\PS_RICARDO\Pessoal\SSEstetica&Saude es-estetica-saude
scp es.tgz usuario@IP_DO_SERVIDOR:/opt/
```
No servidor: `cd /opt && tar xzf es.tgz`. A cada atualização repita e rode `./deploy.sh --sem-pull`.

Depois, no servidor:
```bash
cd /opt/es-estetica-saude
chmod +x deploy.sh
```

## 4. Configurar o `.env` (só no servidor)

```bash
cp .env.production.example .env
nano .env
```

Preencha:

| Chave | Valor |
|---|---|
| `DOMINIO` | `dev.harmonisys.com.br` |
| `APP_URL` | `https://dev.harmonisys.com.br` |
| `COMPOSE_PROFILES` | `caddy` no **Caminho A**; **vazio** no **Caminho B** |
| `APP_PORT` | `8100` (mude se estiver ocupada) |
| `DB_PASSWORD`, `DB_ADMIN_PASSWORD`, `REDIS_PASSWORD` | três senhas **diferentes**, geradas com `openssl rand -base64 32` (evite `#` e aspas) |
| `APP_KEY` | gere no passo abaixo |
| `MAIL_*` | dados do SMTP real (sem isso os lembretes por e-mail não saem) |
| `MAIL_FROM_ADDRESS` | e-mail real do remetente |
| `TURNSTILE_SITE_KEY` e `TURNSTILE_SECRET_KEY` | chaves do widget Turnstile (passo 1). Vazias = sem verificação na entrada |
| `PLATAFORMA_EMAIL` e `PLATAFORMA_SENHA_INICIAL` | administrador do backoffice (a senha é trocada no primeiro acesso) |

Gerar a `APP_KEY` (o `deploy.sh` ainda não pode rodar, falta o `vendor`; por isso o comando abaixo instala as dependências primeiro):
```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml --env-file .env build
docker compose -f docker-compose.yml -f docker-compose.prod.yml --env-file .env run --rm --no-deps app composer install --no-dev --optimize-autoloader
docker compose -f docker-compose.yml -f docker-compose.prod.yml --env-file .env run --rm --no-deps app php artisan key:generate --show
```
Cole o resultado (`base64:...`) em `APP_KEY=`. **Guarde essa chave num cofre**: sem ela, sessões e dados criptografados ficam ilegíveis.

```bash
chmod 600 .env
```

## 5. Primeiro deploy

```bash
./deploy.sh --primeira-vez
```

O script confere o `.env`, atualiza as imagens, instala o PHP, gera o front, sobe os serviços, migra o banco (como dono), cria o papel `es_app`, roda o seed, refaz os caches, espera o `/up` responder e termina com a conferência de produção.

Duração típica na primeira vez: 5 a 10 minutos (download das imagens e do Node).

## 6. HTTPS

**Caminho A (Caddy do Harmonisys).** Já está ligado (`COMPOSE_PROFILES=caddy`). Acompanhe a emissão do certificado:
```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml --env-file .env logs -f caddy
```
Procure `certificate obtained successfully`. Falhas comuns: DNS ainda apontando para outro IP, porta 80 bloqueada ou ocupada.

**Caminho B (proxy já existente).** Acrescente um site para o domínio, apontando para `127.0.0.1:8100`.

- Se o proxy for **Caddy**, no Caddyfile dele:
  ```
  dev.harmonisys.com.br {
      encode zstd gzip
      request_body {
          max_size 25MB
      }
      reverse_proxy 127.0.0.1:8100
  }
  ```
- Se for **Nginx** (o caso da HGTech), use o arquivo pronto `docker/nginx/harmonisys.conf`, com o registro da Cloudflare em *DNS only*:
  ```bash
  sudo cp docker/nginx/harmonisys.conf /etc/nginx/sites-available/harmonisys
  sudo ln -s /etc/nginx/sites-available/harmonisys /etc/nginx/sites-enabled/harmonisys
  sudo nginx -t && sudo systemctl reload nginx
  sudo certbot --nginx -d dev.harmonisys.com.br
  ```
  Depois ligue o *Proxied* e o **Full (strict)** (passo 1). Mexa **só** no site novo; o do AcertFácil não pode mudar.

---

## 7. Conferir que subiu

```bash
curl -I https://dev.harmonisys.com.br/up        # esperado: HTTP 200
docker compose -f docker-compose.yml -f docker-compose.prod.yml --env-file .env ps
docker compose -f docker-compose.yml -f docker-compose.prod.yml --env-file .env exec app php artisan es:producao:verificar
```

A conferência precisa terminar **sem críticos**. Os avisos aceitáveis no início são o do remetente de e-mail (se ainda for de teste).

No navegador:
1. `https://dev.harmonisys.com.br/plataforma` → entre com `PLATAFORMA_EMAIL` e a senha inicial. **Troque a senha agora** (menu do usuário → Perfil).
2. Em *Comercial → Planos*, confira os planos. Em *Clientes → Clínicas*, crie a primeira clínica com o administrador dela e **atribua um plano** (sem plano não há limite).
3. Saia e entre em `https://dev.harmonisys.com.br/` com o administrador da clínica. Cadastre um paciente de teste e gere um PDF.
4. Teste o e-mail:
   ```bash
   docker compose -f docker-compose.yml -f docker-compose.prod.yml --env-file .env exec app php artisan es:email:testar seu@email.com
   ```
   Confira a caixa de entrada e o spam.

## 8. Depois do deploy (obrigatório antes de usar com clientes)

- [ ] Backup fora do servidor: o serviço grava só no volume local. Agende a cópia da pasta de backups para outro lugar (exemplo no [PRODUCAO.md](PRODUCAO.md), seção 5) e **teste uma restauração**.
- [ ] `.env` e `APP_KEY` guardados num cofre.
- [ ] Monitoramento apontando para `https://dev.harmonisys.com.br/up`.
- [ ] Revisão jurídica dos textos de LGPD e contrato de operador de dados com cada clínica.
- [ ] Teste real em celular: cadastro, agenda, exame, portal do paciente.

## 9. Atualizar no futuro

```bash
cd /opt/es-estetica-saude
./deploy.sh              # Git: puxa o código; sem Git: copie o novo antes e use --sem-pull
```

Uma vez por mês, e a cada deploy, o próprio script já atualiza as imagens (`build --pull`) e a conferência final faz a auditoria de CVE do PHP. No front, `npm audit` na sua máquina de desenvolvimento.

## 10. Se algo der errado

| Sintoma | O que ver |
|---|---|
| `deploy.sh` para em "X está vazio no .env" | Preencha a chave citada. |
| `/up` não responde | `docker compose ... logs --tail 80 app`. Quase sempre é `.env` incompleto ou senha do banco diferente da usada na criação do volume. |
| `password authentication failed` | O banco guarda a senha da **primeira** criação. Troque com `ALTER ROLE es PASSWORD '...'` (dono) e rode `es:banco:preparar` (papel `es_app`). |
| Certificado não emitido (Caminho A) | DNS errado, 80 bloqueada, ou outro processo nas portas 80/443 (volte ao passo 0). |
| Página sem estilo | O build do front falhou: rode `./deploy.sh --sem-pull` e leia o trecho do Vite. |
| Lembretes por e-mail não saem | `MAIL_MAILER` ainda `log`, ou SMTP errado: use `es:email:testar` e a ação "Tentar de novo" na fila de lembretes. |
| Precisa voltar uma versão | Restaure o código anterior (Git: `git checkout <versão>`) e rode `./deploy.sh --sem-pull`. Migrações não são desfeitas sozinhas: para voltar dados, use o backup (PRODUCAO.md, seção 5). |

Comandos úteis (substitua `DC` pelo prefixo `docker compose -f docker-compose.yml -f docker-compose.prod.yml --env-file .env`):
```bash
DC logs -f app worker       # logs
DC restart app worker scheduler
DC exec app php artisan horizon:status
```

## Atualizando para a 0.28.0 (cofre das clínicas)

**Antes** de rodar o `deploy.sh`: crie o par de chaves (`docker compose run --rm --no-deps app php artisan es:cofre:gerar-chaves` **já com o código novo**, ou gere numa máquina de desenvolvimento), ponha `COFRE_CHAVE_PUBLICA` no `.env` e a privada em `../es-segredos/cofre_privada` (`chmod 600`). Veja [PRODUCAO.md](PRODUCAO.md), seção 2.

## Atualizando para a 0.35.0 (domínio próprio e verificação na entrada)

Para o servidor que já está no ar em `esteticabeaute.duckdns.org`. Na ordem:

1. Na Cloudflare: passo 1 acima (registro `dev` em *DNS only* e widget Turnstile).
2. No servidor, atualize o código: `cd /opt/es-estetica-saude && ./deploy.sh`.
3. Crie o site novo no Nginx e emita o certificado (passo 6). Depois ligue *Proxied* e **Full (strict)**.
4. No `.env`, troque `DOMINIO=dev.harmonisys.com.br` e `APP_URL=https://dev.harmonisys.com.br`, preencha as duas chaves `TURNSTILE_*` e rode `./deploy.sh --sem-pull`.
5. Confira `https://dev.harmonisys.com.br/login` (a caixa da Cloudflare aparece) e rode `es:producao:verificar`.
6. Só então redirecione o endereço antigo: no arquivo do Nginx que tem `server_name esteticabeaute.duckdns.org`, troque o bloco `location / { ... }` por
   ```nginx
   location / { return 301 https://dev.harmonisys.com.br$request_uri; }
   ```
   e recarregue (`sudo nginx -t && sudo systemctl reload nginx`). Mantenha o DuckDNS ativo: os links do portal já enviados aos pacientes passam por ele.
7. Avise a equipe: será preciso entrar de novo, e o atalho na tela do celular deve ser recriado.

Se ninguém conseguir entrar depois do passo 4, veja `storage/logs` (`Turnstile recusou o acesso`): quase sempre é chave trocada. Esvaziar as duas chaves e rodar `./deploy.sh --sem-pull` desliga a verificação.
