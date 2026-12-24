# Harmonisys: Estética & Saúde

Sistema web para clínicas de estética e saúde cuidarem do atendimento aos pacientes: cadastro, agenda, procedimentos, retorno de manutenção e equipe. Pensado primeiro para celular e tablet, com uso confortável no computador.

Tem dois painéis:

| Painel | Endereço | Quem usa |
|---|---|---|
| **Página inicial** | `/` | Público: apresentação, *Entrar* e *Fale conosco* (`SiteController`, sem sessão nem cookies) |
| **Clínica** | `/login` e `/inicio` | Equipe da clínica (administrador, profissional, recepção) |
| **Plataforma (backoffice)** | `/plataforma` | Equipe Harmonisys: clínicas clientes, planos, suspensão e vendas |

## Stack (a mesma do analisa-facil)

Laravel 12 · PHP 8.4 (FrankenPHP + Octane) · Filament 4 (Livewire) · PostgreSQL 17 · Redis 7 · Horizon · Gotenberg 9 · Pest 3 · Tailwind 4 + Vite · Docker Compose.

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
- **Domínio** em `app/Domain/*` (Contas, Planos, Acesso, Pacientes, Procedimentos, Atendimentos, Financeiro, Estoque, Relatorios, Plataforma, Ajuda); telas em `app/Filament/{Clinica,Plataforma}`.
- **Ajuda** em `resources/ajuda/` (manual e notas da versão em Markdown, lidos pelas páginas *Ajuda* e *Notas da versão*). A primeira versão listada nas notas é a versão do sistema, exibida no fim da página (computador), no rodapé do menu ☰ (celular) e no login.
- **Visual** em [docs/DESIGN-SYSTEM.md](docs/DESIGN-SYSTEM.md); backoffice em [docs/MANUAL-PLATAFORMA.md](docs/MANUAL-PLATAFORMA.md).

## O que ainda não existe (roadmap)

Envio automático pelo WhatsApp (depende de provedor oficial; inclui o link do portal nos lembretes).

**Anotado para depois (segurança):**
- **WhatsApp e SMTP por clínica:** as credenciais vão para o cofre que já existe (`App\Domain\Cofre`).
- **Criptografia dos exames em repouso**: hoje os arquivos ficam em disco sem criptografia. O `app` precisa abrir o exame, então o modelo é chave de dados por clínica protegida por chave mestra (não o sealed box só-escrita). Módulo à parte.

O mapa de aplicação guarda pontos `{id, v, x, y, r, u, nome}` em JSON (v = vista `d`/`f`/`e`, desenho 200x262, r = região 1–14), sanitizados e limitados a 60 em `MapaAplicacao::sanear` (pontos antigos sem vista viram vista de frente); `sexo` (f/m) e `rastreio` (etiquetas e agulha/cânula por região) ficam na própria linha. O desenho vetorial próprio, as zonas e a tabela por região estão em `App\Domain\Aplicacao\RostoAnatomico`, usado pelo campo de toque e pelo PDF. A conta de diluição fica em `App\Domain\Aplicacao\Diluicao` (só aritmética, sem dose sugerida).

v0.10.0: foto do paciente (`FotoPaciente`, disco privado `docs`, entregue só por rotas autenticadas), ficha com abas (`ViewPaciente` + RelationManagers), agenda em calendário (`Pages\Agenda`, `GradeAgenda`; semana e horário em `contas.agenda_*`, tela `ConfiguracaoAgenda`) e login com hero.

v0.11.0: fichas de anamnese (`App\Domain\Fichas`). `FichaModelo` é editável pela clínica; cada `Ficha` guarda a cópia do modelo e, ao ser assinada, o texto aceito, a assinatura (disco privado `docs`) e um hash. As mudanças de situação passam só por `FichaFluxo`; o plano de tratamento usa `mapas_aplicacao` ligado à ficha. A tela do paciente (`/fichas/{id}/termo-do-paciente`) não tem o menu da equipe. A origem dos textos padrão está em `docs/modelos/ORIGEM-DOS-TEXTOS.md` (interno).

O alerta de interações (v0.7.0) é por palavras de atenção cadastradas pela clínica em cada suplemento, cruzadas com alergias e medicamentos da ficha (`App\Domain\Suplementacao\AlertaDeInteracoes`); não há base clínica embutida e o alerta nunca bloqueia.

O portal do paciente (v0.6.0) é por **link pessoal sem senha** (`/p/{token}`; só o hash sha256 fica no banco, validade 7–60 dias, um link ativo por paciente, exige aceite LGPD). Expõe presença, remarcação (pedido) e envio de exames; nenhum dado de saúde.

v0.25.0: financeiro, fase 3 (`App\Domain\Estoque`): fornecedores, compras, estoque opcional por lote e margem (`Financeiro\Margem`). Só `CompraFluxo` e `EstoqueFluxo` gravam; quantidades em centésimos inteiros; saldo é a soma dos movimentos ativos e pode ficar negativo. A baixa parte de `MapaAplicacao::saved` (`conferirMapa`, que pode rodar quantas vezes for) e de `VendaFluxo`; o mapa guarda o produto como texto, casado com o cadastro em `ConsumoDoMapa`. O produto é sempre a última trava.

v0.26.0: financeiro, fase 4: contas a pagar (`DespesaFluxo`, única porta; um pagamento por despesa), compras gerando contas, e `Financeiro\Resultado` por regime de caixa com exportação CSV (`ExportaResultado`). Só o administrador.

v0.27.0: financeiro, fase 5: comissões. A regra é fotografada na venda e na sessão (`comissao`, jsonb); `Financeiro\Comissoes` calcula o devido e o que falta é devido menos o já fechado, então estorno vira linha negativa. Só `ComissaoFluxo` grava fechamentos, que viram contas a pagar.

v0.32.0: o sistema passa a se chamar **Harmonisys**. Nomes internos (`es_app`, comandos `es:`, prefixos de sessão, cache e fila) continuam os mesmos de propósito. No servidor, ajuste só `APP_NAME="Harmonisys"` no `.env` (é o nome do remetente dos e-mails).

v0.31.0: logo da clínica (`Contas\LogoDaClinica`, disco `docs`) no cabeçalho de todos os PDFs (`pdf/partials/marca`) e rodapé padrão posto pelo `ConversorPdf`. As telas de configuração usam a trait `EmConfiguracoes`: uma nova entra em `telasDeConfiguracao()`.

v0.30.0: relatórios (`App\Domain\Relatorios`). Uma classe por relatório em `Lista/`, com o contrato `Definicao`, devolve um `Dados` que a tela, o CSV, o Excel (openspout) e o PDF (Gotenberg) leem. `ProcedimentosExecutados` é a base comum dos valores, com `Financeiro\ValorExecutado`, a mesma conta das comissões. Relatório novo: criar a classe, com `pode()`, e o caso em `Relatorio`. Cada download grava em `relatorios_baixados`, sem o texto da busca.

v0.29.0: financeiro, fase 7: NFS-e direto no Emissor Nacional (`App\Domain\Fiscal\Canais\Nacional`: `Dps`, `Assinador`, `SefinClient`, `Nacional`), validada contra o XSD oficial em `resources/nfse/1.02`. **Ainda não provada contra o governo:** algoritmo de assinatura, nomes dos campos JSON e endereço de testes precisam de um certificado real; até lá `NFSE_PRODUCAO` fica `false`.

v0.28.0: financeiro, fase 6: cofre e nota simulada. **Cofre** (`App\Domain\Cofre`): o `app` só grava (chave pública em `COFRE_CHAVE_PUBLICA`); a privada é um Docker secret que só o `worker` recebe, num arquivo fora do projeto (`es:cofre:gerar-chaves`). **Fiscal** (`App\Domain\Fiscal`): só `NotaFluxo` grava notas; a emissão passa sempre pela fila e `es:notas:conferir` consulta as paradas antes de reenviar. Canais reais implementam `EmissorFiscal`.

v0.24.0: financeiro, fase 2: pacotes de sessões e dispensa de parcela. Só `PacoteFluxo` grava saldo (`pacientes_pacotes`) e baixas (`sessoes_consumidas`); a baixa automática parte dos eventos de `Atendimento` (`PacoteFluxo::conferir`, que pode rodar quantas vezes for). Ordem das travas: atendimento, depois saldos por id.

v0.21.0: financeiro, fase 1 (`App\Domain\Financeiro`): preços, vendas, parcelas e recebimentos. Só `VendaFluxo` grava; valores em centavos com `App\Support\Dinheiro` (nunca `float`); cada item guarda a fotografia de preço e custo; nada se exclui, só se cancela ou estorna; `chave` (uuid) evita gravação em dobro. Acesso em `PermissoesFinanceiro`, desligável por plano (`planos.modulo_financeiro`). Próximas fases em `docs/superpowers/specs/2026-12-21-financeiro-fiscal-design.md`.

## Produção (v0.9.0)

Passo a passo, HTTPS, backup, restauração e e-mail em **[docs/PRODUCAO.md](docs/PRODUCAO.md)**. Conferência técnica: `php artisan es:producao:verificar`.

Já feito: **RLS no PostgreSQL** (políticas por `conta_id`, papel `es_app` sem superusuário, `Rls::semIsolamento` só para a busca do link do portal), **limites do plano** aplicados (`LimitesDoPlano`), backup automático diário (`docker/backup`), proxy HTTPS (Caddy em `docker-compose.prod.yml`), cabeçalhos de segurança, Horizon restrito ao backoffice e `es:email:testar`.

Ainda manual ou fora do sistema:
- **Cópia externa dos backups** (o serviço grava no volume do próprio servidor).
- **Content-Security-Policy**: não existe; precisa de desenho e teste com Filament/Livewire.
- **Exceções ao RLS**: `users` (login acha o usuário antes de saber a clínica), `contas` e `planos`.
- Revisão jurídica dos textos de LGPD e termos de uso, e contrato de operador de dados com cada clínica.
- Cobrança automática dos planos.
