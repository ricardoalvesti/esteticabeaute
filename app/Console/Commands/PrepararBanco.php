<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Cria (ou atualiza) o papel `es_app` e dá a ele só o necessário: ler e gravar dados, sem criar nem alterar tabelas.
 * Com esse papel a aplicação obedece ao RLS. Rode com a conexão do dono do banco (pgsql_admin).
 */
class PrepararBanco extends Command
{
    protected $signature = 'es:banco:preparar {--senha= : Senha do papel (padrão: DB_PASSWORD da aplicação)}';

    protected $description = 'Cria o papel es_app (sem superusuário) e libera as permissões de uso do banco';

    public function handle(): int
    {
        $papel = (string) config('database.connections.pgsql.username');
        $senha = $this->option('senha') ?: (string) config('database.connections.pgsql.password');
        $db = DB::connection('pgsql_admin');
        $dono = (string) $db->selectOne('select current_user as u')->u;

        if ($papel === $dono) {
            $this->error("DB_USERNAME ('{$papel}') é o mesmo usuário do dono do banco. Defina DB_USERNAME=es_app (outro papel) e DB_ADMIN_USERNAME com o dono.");

            return self::FAILURE;
        }

        if ($senha === '') {
            $this->error('Informe a senha do papel com --senha ou em DB_PASSWORD.');

            return self::FAILURE;
        }

        $q = fn (string $nome) => '"'.str_replace('"', '""', $nome).'"';
        $banco = (string) $db->selectOne('select current_database() as d')->d;
        $existe = $db->selectOne('select 1 as e from pg_roles where rolname = ?', [$papel]);
        $senhaSql = $db->getPdo()->quote($senha);

        $db->unprepared(($existe ? 'alter' : 'create')." role {$q($papel)} login nosuperuser nocreatedb nocreaterole nobypassrls password {$senhaSql};");
        $db->unprepared(<<<SQL
            grant connect on database {$q($banco)} to {$q($papel)};
            grant usage on schema public to {$q($papel)};
            grant select, insert, update, delete on all tables in schema public to {$q($papel)};
            grant usage, select on all sequences in schema public to {$q($papel)};
            alter default privileges for role {$q($dono)} in schema public grant select, insert, update, delete on tables to {$q($papel)};
            alter default privileges for role {$q($dono)} in schema public grant usage, select on sequences to {$q($papel)};
        SQL);

        $this->info("Papel {$papel} pronto em {$banco}. A aplicação deve conectar com ele; migrações usam o dono ({$dono}) via pgsql_admin.");

        return self::SUCCESS;
    }
}
