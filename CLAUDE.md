# Harmonisys: Estética & Saúde (guia para o Claude)

Plataforma Laravel 12 + Filament 4 (mesma stack do analisa-facil). Veja o [README](README.md) para rodar e para a arquitetura.

## Regras
- **NUNCA altere nada** em `D:\PS_RICARDO\Pessoal\RAContabilidade\Claude\Sistemas\analisa-facil`: é só consulta. Não leia o `.env` dele.
- Mudança visível ao usuário exige atualizar **`resources/ajuda/manual-do-usuario.md`** e **`resources/ajuda/notas-da-versao.md`** (nova entrada `## X.Y.Z — dd/mm/aaaa` no topo; a primeira é a versão do sistema).
- Todo modelo de clínica usa `PertenceAConta`. Nunca contorne o `ContaScope` fora do backoffice, e sempre em código explícito.
- Textos da interface em português do Brasil, linguagem simples (o público inclui pacientes).
- Priorize poucos cliques: valores padrão, ações em um toque, criação inline. Alvos de toque ≥ 44px.
- Cores e tipografia seguem [docs/DESIGN-SYSTEM.md](docs/DESIGN-SYSTEM.md).
- Resources do Filament: defina `$slug` e use rotas relativas (`'/'`, `'/novo'`, `'/{record}/editar'`). Em closures de Tab ou consulta use o parâmetro `$query` (outro nome é resolvido errado pelo container).
- **Datas e fuso:** o banco e `now()` ficam em UTC. Nunca use `today()`; dia e hora do relógio (`data_hora`, datas de calendário) usam `Fuso::hoje()` / `Fuso::agora()` e não são convertidos. Registro automático (`created_at`, `assinada_em`…) grava com `now()` e se mostra com `Fuso::local()` ou `->timezone(Fuso::nome())`. Veja `App\Support\Fuso`.
- Dados de exemplo são fictícios; nunca coloque dados reais de pacientes em seeds, testes ou logs.

- **RLS no Postgres:** a aplicação conecta como `es_app` (sem superusuário); `ContaAtual` repassa a clínica ao banco. Tabela nova com `conta_id` exige `App\Support\Rls::proteger('tabela')` na migration (filha sem `conta_id`: `Rls::protegerFilha`); um teste falha se esquecer. Consulta "sem isolamento" só com `Rls::semIsolamento()`, de forma explícita e mínima.
- **Migrações rodam com o dono do banco:** `php artisan migrate --database=pgsql_admin`. Depois de tabela nova, `php artisan es:banco:preparar` reaplica as permissões do `es_app`.
- Limites do plano: use `LimitesDoPlano` (usuários ativos e pacientes). Produção: [docs/PRODUCAO.md](docs/PRODUCAO.md).

## Comandos
- Testes: `docker compose exec app php -d memory_limit=512M vendor/bin/pest`
- Front: `node node_modules/vite/bin/vite.js build` (o caminho tem `&`; `npm run` falha no Windows)
- Migrar: `docker compose exec app php artisan migrate --database=pgsql_admin` (o `.env` local tem `DB_USERNAME=es_app` e `DB_ADMIN_USERNAME=es`). Os testes usam o dono (phpunit.xml) e assumem `es_app` só nos testes de RLS.
- Conferir produção: `php artisan es:producao:verificar` · testar e-mail: `php artisan es:email:testar a@b.com`
- Após mudar PHP com Octane: `docker compose exec app php artisan octane:reload`
