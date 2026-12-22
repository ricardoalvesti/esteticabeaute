<?php

namespace App\Domain\Financeiro;

use Illuminate\Support\Facades\DB;

/**
 * As compras lançadas antes do contas a pagar viram contas pagas na data da compra.
 * Roda na migration, com o dono do banco. Pode repetir: só cria o que falta.
 */
class DespesasDasCompras
{
    public static function criar(): void
    {
        DB::statement(<<<'SQL'
            insert into despesas (conta_id, chave, categoria_id, fornecedor_id, compra_id, descricao, valor, vencimento, criada_por, pago_em, valor_pago, paga_por, created_at, updated_at)
            select c.conta_id, c.chave, k.id, c.fornecedor_id, c.id, left('Compra · ' || f.nome || coalesce(' · nota ' || c.nota_numero, ''), 200),
                   c.total, c.data, c.criada_por, c.data, c.total, c.criada_por, now(), now()
            from compras c
            join categorias_despesa k on k.conta_id = c.conta_id and k.sistema = 'compras'
            join fornecedores f on f.id = c.fornecedor_id
            where c.cancelada_em is null and c.total > 0 and not exists (select 1 from despesas d where d.compra_id = c.id)
        SQL);
    }
}
