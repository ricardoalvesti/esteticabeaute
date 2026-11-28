<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Row Level Security do PostgreSQL: segunda barreira do isolamento entre clínicas.
 *
 * O banco só devolve linhas cuja `conta_id` seja igual a `app.conta_id` da sessão (ou todas, com `app.rls_bypass`).
 * Sem clínica definida, nada passa (falha fechada). Vale para a conexão da aplicação (papel sem superusuário):
 * superusuário e dono das tabelas ignoram as políticas, por isso a aplicação NÃO deve conectar com eles em produção.
 *
 * A configuração é por sessão do banco. Com Octane a conexão persiste entre requisições; por isso é zerada
 * ao fim de cada requisição e de cada job (ver AppServiceProvider).
 */
class Rls
{
    public static function ativo(): bool
    {
        return DB::connection()->getDriverName() === 'pgsql';
    }

    /** Define a clínica da sessão do banco (null = nenhuma). */
    public static function definirConta(?int $contaId): void
    {
        if (! self::ativo()) {
            return;
        }

        DB::select("select set_config('app.conta_id', ?, false)", [$contaId === null ? '' : (string) $contaId]);
    }

    public static function limpar(): void
    {
        if (! self::ativo()) {
            return;
        }

        DB::select("select set_config('app.conta_id', '', false), set_config('app.rls_bypass', 'off', false)");
    }

    /**
     * Executa `$fn` vendo TODAS as clínicas. Uso restrito e explícito: a busca do link do portal (antes de saber
     * a clínica), rotinas de manutenção e seeders. Restaura o estado anterior, mesmo com exceção.
     */
    public static function semIsolamento(callable $fn): mixed
    {
        if (! self::ativo()) {
            return $fn();
        }

        $anterior = DB::selectOne("select current_setting('app.rls_bypass', true) as v")->v;
        DB::select("select set_config('app.rls_bypass', 'on', false)");

        try {
            return $fn();
        } finally {
            DB::select("select set_config('app.rls_bypass', ?, false)", [$anterior ?: 'off']);
        }
    }

    /** Expressão da política para tabelas com `conta_id`. */
    public static function expressaoConta(): string
    {
        return "conta_id = nullif(current_setting('app.conta_id', true), '')::bigint"
            ." or coalesce(current_setting('app.rls_bypass', true), 'off') = 'on'";
    }

    /** Liga o RLS numa tabela com `conta_id`. Chame nas migrations de tabelas novas de clínica. */
    public static function proteger(string $tabela): void
    {
        $expr = self::expressaoConta();

        DB::unprepared(<<<SQL
            alter table "{$tabela}" enable row level security;
            drop policy if exists isolamento_conta on "{$tabela}";
            create policy isolamento_conta on "{$tabela}" using ({$expr}) with check ({$expr});
        SQL);
    }

    /** Liga o RLS numa tabela filha (sem `conta_id`): só enxerga linhas cujo pai a clínica enxerga. */
    public static function protegerFilha(string $tabela, string $colunaPai, string $tabelaPai): void
    {
        $expr = "coalesce(current_setting('app.rls_bypass', true), 'off') = 'on' "
            ."or exists (select 1 from \"{$tabelaPai}\" p where p.id = \"{$tabela}\".\"{$colunaPai}\")";

        DB::unprepared(<<<SQL
            alter table "{$tabela}" enable row level security;
            drop policy if exists isolamento_conta on "{$tabela}";
            create policy isolamento_conta on "{$tabela}" using ({$expr}) with check ({$expr});
        SQL);
    }

    /** Tabelas com `conta_id` sem RLS ligado (a menos das exceções conhecidas). */
    public static function tabelasDescobertas(): array
    {
        $excecoes = ['users'];

        $rows = DB::select(<<<'SQL'
            select c.table_name
            from information_schema.columns c
            join pg_class t on t.relname = c.table_name and t.relkind = 'r'
            join pg_namespace n on n.oid = t.relnamespace and n.nspname = c.table_schema
            where c.table_schema = 'public' and c.column_name = 'conta_id' and not t.relrowsecurity
            order by 1
        SQL);

        return array_values(array_diff(array_map(fn ($r) => $r->table_name, $rows), $excecoes));
    }

    /** O papel da conexão atual contorna o RLS (superusuário ou BYPASSRLS)? */
    public static function conexaoIgnoraRls(): bool
    {
        $r = DB::selectOne('select rolsuper or rolbypassrls as ignora from pg_roles where rolname = current_user');

        return (bool) ($r->ignora ?? true);
    }
}
