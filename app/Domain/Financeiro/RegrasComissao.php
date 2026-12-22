<?php

namespace App\Domain\Financeiro;

use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Domain\Financeiro\Models\RegraComissao;
use App\Models\User;
use App\Support\Dinheiro;

/** Escolhe a regra que vale e fotografa: mudar a regra depois não altera o que já foi vendido. */
class RegrasComissao
{
    /** @return array{forma: string, valor: string, no_recebimento: bool, desconta_taxa: bool, desconta_custo: bool}|null */
    public static function fotografia(TipoItem $tipo, int $itemId, ?int $profissionalId): ?array
    {
        // Pacote não gera comissão: quem gera é cada sessão, como procedimento.
        if (! $profissionalId || $tipo === TipoItem::Pacote) {
            return null;
        }

        // Profissional + item > item > profissional + tipo > tipo > profissional > geral.
        $regra = RegraComissao::query()->where('ativo', true)
            ->where(fn ($query) => $query->whereNull('profissional_id')->orWhere('profissional_id', $profissionalId))
            ->where(fn ($query) => $query->whereNull('tipo_item')->orWhere('tipo_item', $tipo->value))
            ->orderBy('id')->get()
            ->filter(fn (RegraComissao $r) => $r->{$tipo->value.'_id'} === null ? $r->procedimento_id === null && $r->exame_id === null && $r->produto_id === null : (int) $r->{$tipo->value.'_id'} === $itemId)
            ->sortBy(fn (RegraComissao $r) => ($r->{$tipo->value.'_id'} !== null ? 4 : ($r->tipo_item !== null ? 2 : 0)) + ($r->profissional_id !== null ? 1 : 0))
            ->last();

        if (! $regra) {
            return null;
        }

        $conta = Conta::findOrFail(app(ContaAtual::class)->exigir());

        return [
            'forma' => $regra->forma,
            'valor' => $regra->valor,
            'no_recebimento' => (bool) ($conta->comissao_no_recebimento ?? true),
            'desconta_taxa' => (bool) $conta->comissao_desconta_taxa,
            'desconta_custo' => (bool) $conta->comissao_desconta_custo,
        ];
    }

    /** O que vem da tela: valor e forma que façam sentido e só ids da própria clínica. */
    public static function conferir(array $dados): void
    {
        $centavos = Dinheiro::doBanco((string) ($dados['valor'] ?? 0));

        match (true) {
            $centavos <= 0 => throw new VendaInvalida('Informe um valor maior que zero.'),
            $dados['forma'] === 'percentual' && $centavos > 10000 => throw new VendaInvalida('A porcentagem vai no máximo até 100%.'),
            ! empty($dados['profissional_id']) && ! User::where('conta_id', app(ContaAtual::class)->exigir())->whereKey($dados['profissional_id'])->exists() => throw new VendaInvalida('Profissional não encontrado.'),
            default => null,
        };

        foreach (TipoItem::cases() as $tipo) {
            $id = $dados[$tipo->value.'_id'] ?? null;

            if ($id && ! $tipo->modelo()::query()->whereKey($id)->exists()) {
                throw new VendaInvalida('Item não encontrado.');
            }
        }
    }
}
