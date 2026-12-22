<?php

namespace App\Domain\Financeiro;

use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Domain\Financeiro\Models\CategoriaDespesa;
use App\Domain\Financeiro\Models\Despesa;
use App\Domain\Financeiro\Models\FechamentoComissao;
use App\Models\User;
use App\Support\Dinheiro;
use App\Support\Fuso;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Única porta de gravação dos fechamentos. Cada um vira uma conta a pagar. */
class ComissaoFluxo
{
    public static function fechar(string $chave, User $profissional, Carbon $ate, Carbon $vencimento, User $autor): FechamentoComissao
    {
        return DB::transaction(function () use ($chave, $profissional, $ate, $vencimento, $autor) {
            // A mesma trava da venda: um fechamento por vez. Recebimento no meio entra no próximo.
            self::travarClinica();

            if ($existente = FechamentoComissao::where('chave', $chave)->first()) {
                return $existente;
            }

            if ($profissional->conta_id !== app(ContaAtual::class)->id()) {
                throw new VendaInvalida('Profissional não encontrado.');
            }

            if ($ate->copy()->startOfDay()->gt(Fuso::hoje())) {
                throw new VendaInvalida('A data final não pode ser no futuro.');
            }

            $linhas = Comissoes::pendentes($ate, $profissional->id);
            $total = $linhas->sum('valor');

            if ($linhas->isEmpty()) {
                throw new VendaInvalida('Nada a fechar até essa data.');
            }

            if ($total <= 0) {
                throw new VendaInvalida('O saldo está zerado ou negativo. O ajuste fica para o próximo fechamento.');
            }

            $fechamento = FechamentoComissao::create([
                'chave' => $chave, 'profissional_id' => $profissional->id, 'ate' => $ate,
                'total' => Dinheiro::paraBanco($total), 'criado_por' => $autor->id,
            ]);

            $linhas->each(fn (array $l) => $fechamento->comissoes()->create([
                'venda_item_id' => $l['venda_item_id'], 'sessao_id' => $l['sessao_id'], 'descricao' => $l['descricao'],
                'data' => $l['data'], 'valor' => Dinheiro::paraBanco($l['valor']),
            ]));

            DespesaFluxo::lancar([
                'chave' => $chave,
                'categoria_id' => CategoriaDespesa::where('sistema', CategoriasPadrao::COMISSOES)->firstOrFail()->id,
                'descricao' => 'Comissão · '.$profissional->name.' · até '.$ate->format('d/m/Y'),
                'valor' => $total,
                'vencimento' => $vencimento,
                'fechamento_id' => $fechamento->id,
            ], $autor);

            return $fechamento->load('comissoes');
        });
    }

    public static function cancelar(FechamentoComissao $fechamento, User $autor, string $motivo): void
    {
        DB::transaction(function () use ($fechamento, $autor, $motivo) {
            self::travarClinica();
            $atual = FechamentoComissao::query()->lockForUpdate()->findOrFail($fechamento->id);

            if ($atual->cancelado_em) {
                throw new VendaInvalida('Este fechamento já foi cancelado.');
            }

            if (Despesa::query()->where('fechamento_id', $atual->id)->lockForUpdate()->get()->contains(fn (Despesa $d) => $d->pago_em !== null && $d->cancelada_em === null)) {
                throw new VendaInvalida('Estorne o pagamento da conta antes de cancelar o fechamento.');
            }

            DespesaFluxo::cancelarDoFechamento($atual, $autor);
            $atual->update(['cancelado_em' => now(), 'cancelado_por' => $autor->id, 'motivo_cancelamento' => $motivo]);
        });
    }

    private static function travarClinica(): void
    {
        Conta::query()->whereKey(app(ContaAtual::class)->exigir())->lock('for no key update')->first();
    }
}
