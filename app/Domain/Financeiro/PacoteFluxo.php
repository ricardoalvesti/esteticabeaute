<?php

namespace App\Domain\Financeiro;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Domain\Financeiro\Models\PacientePacote;
use App\Domain\Financeiro\Models\Pacote;
use App\Domain\Financeiro\Models\PacoteItem;
use App\Domain\Financeiro\Models\RegraComissao;
use App\Domain\Financeiro\Models\SessaoConsumida;
use App\Domain\Financeiro\Models\Venda;
use App\Models\User;
use App\Support\Fuso;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Única porta de gravação do saldo de sessões e das baixas.
 * Ordem das travas, sempre: atendimento e depois os saldos, por id. Assim ninguém trava ninguém em círculo.
 */
class PacoteFluxo
{
    /** Motivos gravados pelo próprio sistema ao devolver uma sessão. */
    public const ALTERADO = 'Atendimento alterado';

    public const EXCLUIDO = 'Atendimento excluído';

    /** Chamado por VendaFluxo ao registrar: cada procedimento de cada pacote vendido vira um saldo. */
    public static function criarSaldos(Venda $venda): void
    {
        foreach ($venda->itens()->where('tipo', TipoItem::Pacote)->get() as $item) {
            $pacote = Pacote::with('itens.procedimento')->findOrFail($item->pacote_id);

            if ($pacote->itens->isEmpty()) {
                throw new VendaInvalida('Este pacote não tem procedimentos.');
            }

            foreach ($pacote->itens as $parte) {
                PacientePacote::create([
                    'venda_id' => $venda->id,
                    'venda_item_id' => $item->id,
                    'paciente_id' => $venda->paciente_id,
                    'procedimento_id' => $parte->procedimento_id,
                    'nome' => $pacote->nome,
                    'procedimento_nome' => $parte->procedimento->nome,
                    'sessoes' => $parte->sessoes * $item->quantidade,
                    'preco_avulso' => $parte->procedimento->preco,
                    'vence_em' => $pacote->validade_meses ? $venda->data->copy()->addMonthsNoOverflow($pacote->validade_meses) : null,
                ]);
            }
        }
    }

    /** Põe a baixa de acordo com o atendimento: usa, devolve ou não faz nada. Pode ser chamado quantas vezes for. */
    public static function conferir(Atendimento $atendimento): ?SessaoConsumida
    {
        $sessao = DB::transaction(function () use ($atendimento) {
            $a = Atendimento::query()->lockForUpdate()->find($atendimento->id);

            if (! $a) {
                return null;
            }

            $uso = SessaoConsumida::with('pacote')->whereNull('estornada_em')->where('atendimento_id', $a->id)->lockForUpdate()->first();
            $realizado = $a->status === StatusAtendimento::Realizado;

            if ($uso && $realizado && $uso->pacote->paciente_id === $a->paciente_id && $uso->pacote->procedimento_id === $a->procedimento_id) {
                return $uso;
            }

            if ($uso) {
                self::desfazer($uso, self::autor(), self::ALTERADO);
            }

            if (! $realizado || ! $a->procedimento_id || self::cobradoAvulso($a)) {
                return null;
            }

            $pacote = self::escolher($a);

            return $pacote ? self::usar($pacote, $a->data_hora, self::autor(), $a) : null;
        });

        $atendimento->unsetRelation('sessao');

        return $sessao;
    }

    /** O atendimento vai ser excluído: a sessão volta para o paciente. */
    public static function devolver(Atendimento $atendimento): void
    {
        DB::transaction(function () use ($atendimento) {
            Atendimento::query()->lockForUpdate()->find($atendimento->id);
            $uso = SessaoConsumida::whereNull('estornada_em')->where('atendimento_id', $atendimento->id)->lockForUpdate()->first();

            if ($uso) {
                self::desfazer($uso, self::autor(), self::EXCLUIDO);
            }
        });
    }

    /** O atendimento mudou de dia: o uso acompanha. Não refaz uma baixa desfeita à mão. */
    public static function acertarDia(Atendimento $atendimento): void
    {
        SessaoConsumida::whereNull('estornada_em')->where('atendimento_id', $atendimento->id)
            ->update(['usada_em' => $atendimento->data_hora->toDateString()]);
    }

    /** Trocou quem atendeu: a comissão da sessão passa para o novo. Não cria nem desfaz baixa. */
    public static function acertarProfissional(Atendimento $atendimento): void
    {
        SessaoConsumida::with('pacote')->whereNull('estornada_em')->where('atendimento_id', $atendimento->id)->get()
            ->each(fn (SessaoConsumida $uso) => $uso->update(['comissao' => self::comissao($uso->pacote, $atendimento)]));
    }

    /**
     * Baixa à mão, sem atendimento: falta que a clínica cobra ou sessão feita antes de usar o sistema.
     *
     * @return Collection<int, SessaoConsumida>
     */
    public static function darBaixa(PacientePacote $pacote, Carbon $dia, User $autor, int $quantidade = 1): Collection
    {
        return DB::transaction(function () use ($pacote, $dia, $autor, $quantidade) {
            $atual = self::travar($pacote);
            $restam = $atual->restantes();

            match (true) {
                $quantidade < 1 => throw new VendaInvalida('Informe pelo menos uma sessão.'),
                $dia->copy()->startOfDay()->gt(Fuso::hoje()) => throw new VendaInvalida('A data do uso não pode ser no futuro.'),
                $atual->vencidoEm($dia) => throw new VendaInvalida('Este pacote venceu. Prorrogue antes de dar baixa.'),
                $restam === 0 => throw new VendaInvalida('Não há mais sessões neste pacote.'),
                $quantidade > $restam => throw new VendaInvalida($restam === 1 ? 'Só resta 1 sessão neste pacote.' : "Só restam {$restam} sessões neste pacote."),
                default => null,
            };

            return Collection::times($quantidade, fn () => self::usar($atual, $dia, $autor));
        });
    }

    public static function desfazer(SessaoConsumida $sessao, ?User $autor, string $motivo): void
    {
        DB::transaction(function () use ($sessao, $autor, $motivo) {
            $atual = SessaoConsumida::query()->lockForUpdate()->findOrFail($sessao->id);

            if ($atual->estornada_em) {
                throw new VendaInvalida('Esta baixa já foi desfeita.');
            }

            $atual->update(['estornada_em' => now(), 'estornada_por' => $autor?->id, 'motivo_estorno' => $motivo]);
        });
    }

    /** O paciente desistiu: o que sobrou não pode mais ser usado. Não mexe nas parcelas. */
    public static function encerrar(PacientePacote $pacote, User $autor, string $motivo): void
    {
        DB::transaction(fn () => self::travar($pacote)->update(['encerrado_em' => now(), 'encerrado_por' => $autor->id, 'motivo_encerramento' => $motivo]));
    }

    public static function prorrogar(PacientePacote $pacote, Carbon $ate): void
    {
        DB::transaction(function () use ($pacote, $ate) {
            $atual = self::travar($pacote);

            if ($ate->copy()->startOfDay()->lt(Fuso::hoje())) {
                throw new VendaInvalida('A nova validade não pode estar no passado.');
            }

            $atual->update(['vence_em' => $ate]);
        });
    }

    /** O procedimento está em algum pacote, à venda ou já vendido? Mesmo todo usado: uma baixa desfeita precisa dele. */
    public static function usaProcedimento(int $procedimentoId): bool
    {
        return PacoteItem::where('procedimento_id', $procedimentoId)->exists()
            || PacientePacote::where('procedimento_id', $procedimentoId)->exists();
    }

    /** Há cobrança ativa deste atendimento com o próprio procedimento, fora de pacote? */
    private static function cobradoAvulso(Atendimento $a): bool
    {
        return Venda::ativas()->where('atendimento_id', $a->id)
            ->whereHas('itens', fn ($query) => $query->where('tipo', TipoItem::Procedimento)->where('procedimento_id', $a->procedimento_id))
            ->exists();
    }

    /** O saldo a usar neste atendimento: o que vence antes; sem validade fica por último. Volta já travado. */
    private static function escolher(Atendimento $a): ?PacientePacote
    {
        $anterior = self::encerradoDepoisDoUso($a);
        $ids = PacientePacote::query()->where('paciente_id', $a->paciente_id)->where('procedimento_id', $a->procedimento_id)
            ->where(fn ($query) => $query->whereNull('encerrado_em')->orWhere('id', $anterior))->orderBy('id')->lockForUpdate()->pluck('id');

        // Só depois da trava dá para confiar na contagem e na venda.
        return PacientePacote::with('venda')->withCount('usosAtivos')->whereIn('id', $ids)->get()
            ->filter(fn (PacientePacote $p) => $p->venda->cancelada_em === null && ($p->encerrado_em === null || $p->id === $anterior)
                && $p->restantes() > 0 && ! $p->vencidoEm($a->data_hora)
                && ($p->venda->data->toDateString() <= $a->data_hora->toDateString() || $p->venda->atendimento_id === $a->id))
            ->sortBy(fn (PacientePacote $p) => [$p->id === $anterior ? 0 : 1, $p->vence_em?->toDateString() ?? '9999-12-31', $p->id])
            ->first();
    }

    /** Pacote encerrado depois que este atendimento já tinha usado uma sessão dele: refazer o atendimento volta a usá-la. */
    private static function encerradoDepoisDoUso(Atendimento $a): ?int
    {
        $ultima = SessaoConsumida::with('pacote')->where('atendimento_id', $a->id)->latest('id')->first();
        $fim = $ultima?->pacote->encerrado_em;

        return $fim && $ultima->motivo_estorno === self::ALTERADO && $ultima->created_at->lte($fim) && $ultima->estornada_em->gte($fim)
            ? $ultima->paciente_pacote_id : null;
    }

    /** Saldo travado e em condição de mudar (nem cancelado, nem encerrado). */
    private static function travar(PacientePacote $pacote): PacientePacote
    {
        PacientePacote::query()->lockForUpdate()->findOrFail($pacote->id);
        $atual = PacientePacote::with('venda')->findOrFail($pacote->id);

        if ($atual->venda->cancelada_em || $atual->encerrado_em) {
            throw new VendaInvalida('Este pacote não está ativo.');
        }

        return $atual;
    }

    private static function usar(PacientePacote $pacote, Carbon $dia, ?User $autor, ?Atendimento $a = null): SessaoConsumida
    {
        return $pacote->usos()->create(['atendimento_id' => $a?->id, 'usada_em' => $dia->toDateString(), 'registrada_por' => $autor?->id, 'comissao' => self::comissao($pacote, $a)]);
    }

    /** A regra do momento para quem atendeu. Baixa à mão, sem atendimento, não gera comissão. */
    private static function comissao(PacientePacote $pacote, ?Atendimento $a): ?array
    {
        // Pacote vendido antes da primeira regra não gera comissão.
        $desde = RegraComissao::query()->min('created_at');

        if (! $a?->profissional_id || ! $pacote->procedimento_id || $desde === null || $pacote->venda->created_at->lt($desde)) {
            return null;
        }

        $foto = RegrasComissao::fotografia(TipoItem::Procedimento, $pacote->procedimento_id, $a->profissional_id);

        return $foto === null ? null : $foto + ['profissional_id' => $a->profissional_id, 'custo' => $pacote->procedimento?->custo];
    }

    private static function autor(): ?User
    {
        $u = auth()->user();

        return $u instanceof User ? $u : null;
    }
}
