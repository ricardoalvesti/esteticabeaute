<?php

namespace App\Domain\Relatorios\Lista;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Mensagens\Models\MensagemPronta;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Relatorios\Coluna;
use App\Domain\Relatorios\Dados;
use App\Domain\Relatorios\Definicao;
use App\Domain\Relatorios\Filtro;
use App\Domain\Relatorios\TipoColuna;
use App\Models\User;
use App\Support\Fuso;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Query\Builder;

class Retornos implements Definicao
{
    public function titulo(): string
    {
        return 'Retornos a combinar';
    }

    public function descricao(): string
    {
        return 'Hora da manutenção e nada marcado na agenda.';
    }

    public function assunto(): string
    {
        return 'Pacientes';
    }

    public function icone(): Heroicon
    {
        return Heroicon::OutlinedArrowPath;
    }

    public function usaPeriodo(): bool
    {
        return false;
    }

    public function usaProfissional(): bool
    {
        return false;
    }

    public function pode(User $u): bool
    {
        return true;
    }

    public function dados(Filtro $f, User $u): Dados
    {
        $colunas = [
            new Coluna('paciente', 'Paciente', TipoColuna::Paciente),
            new Coluna('procedimento', 'Procedimento'),
            new Coluna('ultima', 'Última vez', TipoColuna::Data),
            new Coluna('previsto', 'Retorno previsto', TipoColuna::Data),
            new Coluna('situacao', 'Situação', TipoColuna::Selo),
            new Coluna('whatsapp', '', TipoColuna::WhatsApp),
        ];

        $hoje = Fuso::hoje();
        $mensagem = MensagemPronta::doTipo('retorno');
        $conta = $u->conta;

        $linhas = Atendimento::query()->with(['paciente', 'procedimento', 'profissional'])
            ->where('status', StatusAtendimento::Realizado->value)
            ->where('retorno_previsto_em', '<=', $hoje->copy()->addDays(30)->toDateString())
            ->whereIn('paciente_id', Paciente::query()->where('ativo', true)->select('id'))
            ->whereNotExists(fn (Builder $query) => $this->jaResolvido($query, $hoje))
            ->orderBy('retorno_previsto_em')->orderBy('id')->get()
            ->map(fn (Atendimento $a) => [
                'atendimento_id' => $a->id,
                'paciente' => $a->paciente->nome,
                'procedimento' => $a->procedimento?->nome ?? 'Sem procedimento',
                'ultima' => $a->data_hora,
                'previsto' => $a->retorno_previsto_em,
                'situacao' => $a->retorno_previsto_em->lt($hoje) ? 'Atrasado' : 'A combinar',
                'whatsapp' => $mensagem ? $mensagem->link($a->paciente, $a, $conta) : $a->paciente->linkWhatsapp(),
            ])->toBase();
        $linhas = Dados::buscar($linhas, $colunas, $f->busca);

        return new Dados($colunas, $linhas, [
            ['Para combinar', (string) $linhas->count()],
            ['Atrasados', (string) $linhas->where('situacao', 'Atrasado')->count()],
        ], 'Retornos vencidos e dos próximos 30 dias. Quem já tem o mesmo procedimento marcado, ou já o refez, não aparece.');
    }

    /** O mesmo procedimento está marcado de hoje em diante, ou foi feito de novo depois. */
    private function jaResolvido(Builder $query, \DateTimeInterface $hoje): void
    {
        $query->from('atendimentos as outro')
            ->whereColumn('outro.paciente_id', 'atendimentos.paciente_id')
            ->whereRaw('outro.procedimento_id is not distinct from atendimentos.procedimento_id')
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->where('outro.status', StatusAtendimento::Agendado->value)->where('outro.data_hora', '>=', $hoje))
                ->orWhere(fn (Builder $query) => $query->where('outro.status', StatusAtendimento::Realizado->value)
                    ->whereRaw('(outro.data_hora, outro.id) > (atendimentos.data_hora, atendimentos.id)')));
    }
}
