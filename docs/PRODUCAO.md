# Guia de produção — E&S Estética e Saúde

Para a equipe técnica. Este guia coloca o sistema no ar num servidor próprio (Docker), com HTTPS, banco isolado por clínica, backup e e-mail. Termine sempre rodando a conferência:

```
docker compose exec app php artisan es:producao:verificar
```

Ela falha (código de saída 1) se algo **crítico** estiver errado.

## 1. O que é preciso

- Servidor Linux com Docker (Compose 2.24+), 2 vCPU / 4 GB de RAM como ponto de partida.
- Um **domínio** apontando (registro A/AAAA) para o IP do servidor. As portas 80 e 443 precisam estar liberadas (o Caddy emite e renova o certificado sozinho).
- Um servidor de e-mail (SMTP) para os lembretes: o do provedor do domínio, Amazon SES, Brevo, Mailgun, etc.

## 2. Preparar a configuração

1. Copie `.env.production.example` para `.env` **no servidor** e preencha tudo.
2. Senhas: `DB_PASSWORD` (papel da aplicação), `DB_ADMIN_PASSWORD` (dono do banco, usado em migrações e backup) e `REDIS_PASSWORD`, todas longas e diferentes.
3. `APP_KEY`: `docker compose run --rm app php artisan key:generate --show` e cole no `.env`.
4. `APP_URL=https://seu.dominio` e `DOMINIO=seu.dominio`.

> **Atenção:** `POSTGRES_PASSWORD` só vale na primeira criação do volume do banco. Se o volume já existia, troque a senha do dono com `ALTER ROLE es PASSWORD '...'`.

## 3. Subir

```
docker compose -f docker-compose.yml -f docker-compose.prod.yml --env-file .env up -d --build
docker compose exec app composer install --no-dev --optimize-autoloader
docker run --rm -v "$PWD":/app -w /app node:22-alpine sh -c "npm ci && npx vite build"   # a imagem do app não tem Node
docker compose exec app php artisan migrate --database=pgsql_admin --force
docker compose exec app php artisan es:banco:preparar
docker compose exec app php artisan db:seed --force      # planos e administrador do backoffice
docker compose exec app php artisan config:cache && docker compose exec app php artisan route:cache && docker compose exec app php artisan view:cache
docker compose restart app worker scheduler
```

O script **`deploy.sh`** faz todos esses passos (e a atualização) de uma vez; o roteiro para o servidor da HGTech está em [DEPLOY-HGTECH.md](DEPLOY-HGTECH.md). Servidor que já tem proxy nas portas 80/443: deixe `COMPOSE_PROFILES` vazio no `.env` e aponte o proxy para `127.0.0.1:APP_PORT`.

Em cada **atualização**: coloque o código novo, `composer install --no-dev`, build do front, `migrate --database=pgsql_admin`, `es:banco:preparar` (reaplica permissões em tabelas novas), caches e `docker compose restart app worker scheduler`.

## 4. Isolamento entre clínicas (RLS)

- A aplicação conecta como **`es_app`**: papel sem superusuário e sem `BYPASSRLS`. O PostgreSQL só mostra linhas da clínica ativa (`app.conta_id`). Sem clínica definida, nenhuma linha passa.
- Migrações e backup usam o **dono do banco** (`DB_ADMIN_*`), que ignora o RLS. **Nunca** coloque o dono em `DB_USERNAME`: o comando de conferência acusa isso como crítico.
- Tabela nova de clínica: tenha `conta_id` e chame `App\Support\Rls::proteger('tabela')` na migration (filha sem `conta_id`: `Rls::protegerFilha`). Um teste automatizado falha se alguma tabela com `conta_id` ficar sem RLS.
- Exceções conscientes: `users` (o login precisa achar o usuário antes de saber a clínica) e `contas`/`planos` (cadastro do backoffice). A busca do link do portal do paciente é a única consulta que roda "sem isolamento", por token e dentro de `Rls::semIsolamento`.

## 5. Backup e restauração

O serviço `backup` faz, a cada 24 h, `pg_dump` (formato custom) e um `.tgz` dos arquivos de exames para o volume `backups`, mantendo 14 dias. O arquivo `ULTIMO_OK` marca o último sucesso e é conferido por `es:producao:verificar`.

**Copie para fora do servidor.** Backup no mesmo disco não protege contra perda do servidor. Exemplo diário com `rclone` para um bucket (S3, Backblaze, etc.), numa tarefa do servidor:

```
docker run --rm -v es_backups:/backups:ro -v ~/.config/rclone:/config/rclone rclone/rclone sync /backups remoto:es-backups
```

**Restaurar** (num banco novo, para conferir, ou no lugar do atual em caso de desastre):

```
docker compose exec -T postgres psql -U es -d postgres -c "create database es_restaurado"
docker compose run --rm backup sh -c "pg_restore -h postgres -U es -d es_restaurado --no-owner /backups/db-AAAAMMDD-HHMMSS.dump"
docker run --rm -v es_storage-docs:/docs -v es_backups:/backups:ro alpine tar -xzf /backups/docs-AAAAMMDD-HHMMSS.tgz -C /docs   # arquivos de exames
```

Depois de restaurar no lugar do banco principal, rode `php artisan es:banco:preparar` para reaplicar as permissões do `es_app`. **Teste a restauração** ao menos uma vez antes de abrir para clientes e a cada trimestre.

## 6. E-mail

Configure `MAIL_*` e envie um teste:

```
docker compose exec app php artisan es:email:testar voce@email.com
```

Use remetente de um domínio seu com SPF/DKIM configurados no provedor, ou os lembretes caem no spam. E-mails que falham aparecem em *Lembretes* como **Falhou**, com o botão **Tentar de novo**.

## 7. Acessos e senhas

- Backoffice em `/plataforma`: crie o administrador com `PLATAFORMA_EMAIL` e `PLATAFORMA_SENHA_INICIAL` no seeder e **troque a senha no primeiro acesso** (Perfil). Depois apague `PLATAFORMA_SENHA_INICIAL` do `.env`.
- Horizon (`/horizon`, filas) só abre para quem estiver logado no backoffice. Usuários das clínicas nunca entram.
- Não exponha as portas do PostgreSQL, do Redis nem do Gotenberg na internet (o compose de produção já não publica nenhuma delas).

## 8. Cabeçalhos de segurança

O sistema envia `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy` e, em HTTPS de produção, `Strict-Transport-Security`. **Não há Content-Security-Policy**: Filament e Livewire usam scripts embutidos, então uma CSP precisa ser desenhada e testada à parte.

## 9. Atualizações de segurança (CVE)

O `es:producao:verificar` roda `composer audit` e acusa como crítico qualquer pacote PHP com aviso de segurança (precisa de internet). Para o resto, rotina **mensal e a cada deploy**:

```powershell
docker compose pull                     # postgres, redis, gotenberg
docker compose build --pull             # PHP/FrankenPHP: traz o sistema operacional atualizado
docker pull caddy:2                     # proxy HTTPS (produção)
docker compose up -d
docker compose exec app php artisan es:producao:verificar
npm audit                               # pacotes do front (na máquina que gera o build)
```

As imagens usam tags de série (`postgres:17`, `redis:7`, `gotenberg:8`, `caddy:2`), que recebem correções sem mudar de versão maior. Mudança de versão maior (Laravel 13, Filament 5, PostgreSQL 18) é migração planejada, com testes. Dependabot/Renovate exigem repositório Git e ainda não estão ligados. Cópias do PostgreSQL só sobem de versão maior com dump e restauração (seção 5).

### Gotenberg 8 (pendência conhecida, conferida em 03/12/2026)

A 8.40.0 é a última versão da série 8. Há avisos sem correção nela; a correção definitiva é migrar para o **Gotenberg 9** (versão maior, ainda não aplicada). Enquanto isso, o `docker-compose.yml` desliga o LibreOffice, as rotas de PDF, o webhook, o `downloadFrom`, o JavaScript e o acesso do Chromium à rede, e o serviço não publica porta nenhuma.

| Aviso | Severidade | Situação com a configuração atual |
|---|---|---|
| GHSA-3v3v-7mvv-p8cw (SSRF por documento assinado) | Crítica | Rota do LibreOffice desligada |
| GHSA-2m5g-g83x-jqp7 (negação de serviço nas rotas Markdown) | Alta | **Continua**: não há como desligar só essa rota. Só alcançável de dentro da rede do Docker; o sistema não a usa |
| GHSA-w3mr-8whx-jc49 (leitura de arquivos) | Alta | Depende de opção que não ligamos |
| GHSA-7wvh-7j69-w56q (porta de depuração do Chromium) | Média | Bloqueada por `CHROMIUM_DENY_PRIVATE_IPS` |
| GHSA-2hmf-8jxv-q3p7 (leitura de PDF) | Média | Rotas de PDF desligadas |
| GHSA-vx35-gjgc-xcch (ZIP extraído no Windows) | Média | Não se aplica: o sistema não gera nem extrai ZIP |
| GHSA-f47w-2mr6-4rwm (regras do LibreOffice) | Baixa | LibreOffice desligado |
| GHSA-g85v-3gpx-4gw5 (dados em log de depuração) | Baixa | Não se aplica: o log fica no nível padrão (`info`) |

## 10. Antes de abrir para clientes

- [ ] `es:producao:verificar` sem críticos (inclui a auditoria de CVE).
- [ ] Imagens Docker atualizadas (seção 9).
- [ ] Restauração do backup testada (seção 5) e cópia externa funcionando.
- [ ] E-mail de teste recebido, fora do spam.
- [ ] Revisão jurídica dos textos de LGPD, termos de uso e política de privacidade (responsabilidade de quem contrata, não do sistema).
- [ ] Contrato de operador de dados entre a plataforma e cada clínica (a clínica é a controladora dos dados dos pacientes).
- [ ] Plano de cada clínica definido no backoffice (os limites de usuários e pacientes só valem com plano atribuído).
- [ ] Teste com pessoas reais, em celular de verdade: cadastro, agenda, exame, portal do paciente.
- [ ] Monitoramento de disponibilidade apontando para `https://seu.dominio/up`.
