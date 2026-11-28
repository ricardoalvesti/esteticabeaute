# E&S — Estética e Saúde

Sistema web para clínicas de estética e saúde cuidarem do atendimento aos pacientes: cadastro, agenda, procedimentos, retorno de manutenção e equipe. Pensado primeiro para celular e tablet, com uso confortável no computador.

Tem dois painéis:

| Painel | Endereço | Quem usa |
|---|---|---|
| **Clínica** | `/` | Equipe da clínica (administrador, profissional, recepção) |
| **Plataforma (backoffice)** | `/plataforma` | Equipe E&S: clínicas clientes, planos, suspensão e vendas |

## Stack (a mesma do analisa-facil)

Laravel 12 · PHP 8.4 (FrankenPHP + Octane) · Filament 4 (Livewire) · PostgreSQL 17 · Redis 7 · Horizon · Gotenberg 8 · Pest 3 · Tailwind 4 + Vite · Docker Compose.

## Rodando localmente

Requisitos: Docker e Node 20+.

```powershell
Copy-Item .env.example .env
docker compose build
docker compose run --rm --no-deps app composer install
docker compose run --rm --no-deps app php artisan key:generate
docker compose run --rm --no-deps app php artisan migrate --database=pgsql_admin --force
docker compose run --rm --no-deps app php artisan es:banco:preparar
docker compose run --rm --no-deps app php artisan db:seed --force
npm install
node node_modules/vite/bin/vite.js build
docker compose up -d
```

> **Dois papéis no banco.** A aplicação conecta como `es_app` (`DB_USERNAME`, sem superusuário, obedece ao RLS); migrações usam o dono `es` (`DB_ADMIN_USERNAME`, via `--database=pgsql_admin`). `es:banco:preparar` cria o `es_app` e libera as permissões; rode-o de novo depois de migrações com tabelas novas.

> No Windows, se o caminho da pasta tiver `&`, rode o Vite com `node node_modules/vite/bin/vite.js build`: o atalho `npm run build` falha por causa do `&`.

- Aplicação: <http://localhost:8100> · PostgreSQL no host: porta `5433`.
- Defina `PLATAFORMA_SENHA_INICIAL` no `.env` **antes** do seed para criar o administrador do backoffice (`PLATAFORMA_EMAIL`). **Troque a senha no primeiro acesso.**
- Com `APP_ENV=local` e `DEMO_CLINICA=true` o seed cria a **Clínica Aurora (demonstração)**, com dados fictícios: `admin@aurora.demo` e `recepcao@aurora.demo` (senha de demonstração no `DemoClinicaSeeder`; só para uso local).

## Testes

```powershell
docker compose exec postgres psql -U es -d postgres -c "CREATE DATABASE es_estetica_saude_testing"
docker compose exec app php -d memory_limit=512M vendor/bin/pest
```

Cobrem isolamento entre clínicas, cálculo de retorno, CPF, leitura da ajuda e carregamento de todas as telas dos dois painéis.

## Arquitetura

- **Multi-clínica (tenant = `Conta`).** `ContaAtual` (scoped, seguro no Octane) + `ContaScope` (filtra por clínica; sem clínica ativa não devolve nada) + trait `PertenceAConta` (preenche `conta_id` e recusa gravar em outra clínica). Middleware `DefinirContaAtual` define a clínica e bloqueia contas suspensas ou canceladas.
- **Domínio** em `app/Domain/*` (Contas, Planos, Acesso, Pacientes, Procedimentos, Atendimentos, Plataforma, Ajuda); telas em `app/Filament/{Clinica,Plataforma}`.
- **Ajuda** em `resources/ajuda/` (manual e notas da versão em Markdown, lidos pelas páginas *Ajuda* e *Notas da versão*). A primeira versão listada nas notas é a versão do sistema, exibida no rodapé do menu e do login.
- **Visual** em [docs/DESIGN-SYSTEM.md](docs/DESIGN-SYSTEM.md); backoffice em [docs/MANUAL-PLATAFORMA.md](docs/MANUAL-PLATAFORMA.md).

## O que ainda não existe (roadmap)

Envio automático pelo WhatsApp (depende de provedor oficial; inclui o link do portal nos lembretes).

O mapa de aplicação (v0.8.0) guarda pontos `{x, y, u, nome}` em JSON (%, desenho 100x120), sanitizados e limitados a 60 em `MapaAplicacao::sanear`; a conta de diluição fica em `App\Domain\Aplicacao\Diluicao` (só aritmética, sem dose sugerida). O desenho do rosto é um partial Blade (`partials/rosto-base`) compartilhado entre o campo de toque e o PDF.

O alerta de interações (v0.7.0) é por palavras de atenção cadastradas pela clínica em cada suplemento, cruzadas com alergias e medicamentos da ficha (`App\Domain\Suplementacao\AlertaDeInteracoes`); não há base clínica embutida e o alerta nunca bloqueia.

O portal do paciente (v0.6.0) é por **link pessoal sem senha** (`/p/{token}`; só o hash sha256 fica no banco, validade 7–60 dias, um link ativo por paciente, exige aceite LGPD). Expõe presença, remarcação (pedido) e envio de exames; nenhum dado de saúde.

## Produção (v0.9.0)

Passo a passo, HTTPS, backup, restauração e e-mail em **[docs/PRODUCAO.md](docs/PRODUCAO.md)**. Conferência técnica: `php artisan es:producao:verificar`.

Já feito: **RLS no PostgreSQL** (políticas por `conta_id`, papel `es_app` sem superusuário, `Rls::semIsolamento` só para a busca do link do portal), **limites do plano** aplicados (`LimitesDoPlano`), backup automático diário (`docker/backup`), proxy HTTPS (Caddy em `docker-compose.prod.yml`), cabeçalhos de segurança, Horizon restrito ao backoffice e `es:email:testar`.

Ainda manual ou fora do sistema:
- **Cópia externa dos backups** (o serviço grava no volume do próprio servidor).
- **Content-Security-Policy**: não existe; precisa de desenho e teste com Filament/Livewire.
- **Exceções ao RLS**: `users` (login acha o usuário antes de saber a clínica), `contas` e `planos`.
- Revisão jurídica dos textos de LGPD e termos de uso, e contrato de operador de dados com cada clínica.
- Cobrança automática dos planos.
