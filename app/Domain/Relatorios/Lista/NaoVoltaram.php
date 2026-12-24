<?php

namespace App\Domain\Relatorios\Lista;

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Financeiro\Models\Recebimento;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Domain\Mensagens\Models\MensagemPronta;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Relatorios\Coluna;
use App\Domain\Relatorios\Dados;
use App\Domain\Relatorios\Definicao;
use App\Domain\Relatorios\Filtro;
use App\Domain\Relatorios\TipoColuna;
use App\Models\User;
use App\Support\Dinheiro;
use App\Support\Fuso;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

class NaoVoltaram implements Definicao
{
    private const MESES = 6;

    public function titulo(): string
    {
        return 'Pacientes que não voltaram';
    }

    public function descricao(): string
    {
        return 'Sem atendimento há 6 meses ou mais.';
    }

    public function assunto(): string
    {
        return 'Pacientes';
    }

    public function icone(): Heroicon
    {
        return Heroicon::OutlinedClock;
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
        return $u->papel !== PapelUsuario::Profissional;
    }

    public function dados(Filtro $f, User $u): Dados
    {
        $comValor = PermissoesFinanceiro::vende($u);
        $colunas = [
            new Coluna('paciente', 'Paciente', TipoColuna::Paciente),
            new Coluna('ultima', 'Última visita', TipoColuna::Data),
            new Coluna('procedimento', 'Último procedimento'),
            new Coluna('visitas', 'Visitas', TipoColuna::Numero),
            ...($comValor ? [new Coluna('gasto', 'Já gastou', TipoColuna::Dinheiro)] : []),
            new Coluna('whatsapp', '', TipoColuna::WhatsApp),
        ];

        $hoje = Fuso::hoje();
        $mensagem = MensagemPronta::doTipo('retorno');
        $conta = $u->conta;
        $gastos = $comValor ? $this->gastos() : collect();
        $visitas = Atendimento::query()->where('status', StatusAtendimento::Realizado->value)
            ->groupBy('paciente_id')->selectRaw('paciente_id, count(distinct data_hora::date) as dias')->toBase()->pluck('dias', 'paciente_id');

        $linhas = Atendimento::query()->with(['paciente', 'procedimento', 'profissional'])
            ->where('status', StatusAtendimento::Realizado->value)
            ->where('data_hora', '<=', $hoje->copy()->subMonthsNoOverflow(self::MESES)->endOfDay())
            ->whereIn('paciente_id', Paciente::query()->where('ativo', true)->select('id'))
            ->whereNotExists(fn (Builder $query) => $this->voltouOuMarcou($query, $hoje))
            ->orderBy('data_hora')->orderBy('id')->get()
            ->map(fn (Atendimento $a) => [
                'paciente' => $a->paciente->nome,
                'ultima' => $a->data_hora,
                'procedimento' => $a->procedimento?->nome ?? 'Sem procedimento',
                'visitas' => (int) $visitas[$a->paciente_id],
                ...($comValor ? ['gasto' => Dinheiro::doBanco($gastos[$a->paciente_id] ?? 0)] : []),
                'whatsapp' => $mensagem ? $mensagem->link($a->paciente, $a, $conta) : $a->paciente->linkWhatsapp(),
            ])->toBase();
        $linhas = Dados::buscar($linhas, $colunas, $f->busca);

        return new Dados($colunas, $linhas, [
            ['Pacientes', (string) $linhas->count()],
        ], 'Quem já tem horário marcado não aparece.'.($comValor ? ' “Já gastou” é o que o paciente já pagou na clínica.' : ''));
    }

    /** Foi atendido de novo depois, ou tem horário marcado de hoje em diante. */
    private function voltouOuMarcou(Builder $query, \DateTimeInterface $hoje): void
    {
        $query->from('atendimentos as outro')
            ->whereColumn('outro.paciente_id', 'atendimentos.paciente_id')
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->where('outro.status', StatusAtendimento::Agendado->value)->where('outro.data_hora', '>=', $hoje))
                ->orWhere(fn (Builder $query) => $query->where('outro.status', StatusAtendimento::Realizado->value)
                    ->whereRaw('(outro.data_hora, outro.id) > (atendimentos.data_hora, atendimentos.id)')));
    }

    /** @return Collection<int, string> o que cada paciente já pagou */
    private function gastos(): Collection
    {
        return Recebimento::query()
            ->join('parcelas', 'parcelas.id', '=', 'recebimentos.parcela_id')
            ->join('vendas', 'vendas.id', '=', 'parcelas.venda_id')
            ->whereNull('recebimentos.estornado_em')
            ->groupBy('vendas.paciente_id')->selectRaw('vendas.paciente_id, sum(recebimentos.valor) as pago')->toBase()->pluck('pago', 'paciente_id');
    }
}
