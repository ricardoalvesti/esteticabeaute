<?php

namespace App\Domain\Relatorios\Lista;

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Relatorios\Coluna;
use App\Domain\Relatorios\Dados;
use App\Domain\Relatorios\Definicao;
use App\Domain\Relatorios\Filtro;
use App\Domain\Relatorios\TipoColuna;
use App\Models\User;
use Filament\Support\Icons\Heroicon;

class Faltas implements Definicao
{
    public function titulo(): string
    {
        return 'Faltas e cancelamentos';
    }

    public function descricao(): string
    {
        return 'Quem faltou ou cancelou, para remarcar.';
    }

    public function assunto(): string
    {
        return 'Atendimentos';
    }

    public function icone(): Heroicon
    {
        return Heroicon::OutlinedExclamationCircle;
    }

    public function usaPeriodo(): bool
    {
        return true;
    }

    public function usaProfissional(): bool
    {
        return true;
    }

    public function pode(User $u): bool
    {
        return true;
    }

    public function dados(Filtro $f, User $u): Dados
    {
        $colunas = [
            new Coluna('paciente', 'Paciente', TipoColuna::Paciente),
            new Coluna('data', 'Data', TipoColuna::DataHora),
            new Coluna('procedimento', 'Procedimento'),
            new Coluna('profissional', 'Profissional'),
            new Coluna('situacao', 'Situação', TipoColuna::Selo),
            new Coluna('whatsapp', '', TipoColuna::WhatsApp),
        ];

        // O profissional só vê os seus, qualquer que seja o filtro.
        $profissional = $u->papel === PapelUsuario::Profissional ? $u->id : $f->profissionalId;
        $agenda = Atendimento::query()
            ->whereBetween('data_hora', [$f->de->copy()->startOfDay(), $f->ate->copy()->endOfDay()])
            ->when($profissional, fn ($query) => $query->where('profissional_id', $profissional));
        $marcados = (clone $agenda)->count();

        $linhas = $agenda->with(['paciente', 'procedimento', 'profissional'])
            ->whereIn('status', [StatusAtendimento::Faltou->value, StatusAtendimento::Cancelado->value])
            ->orderByDesc('data_hora')->orderByDesc('id')->get()
            ->map(fn (Atendimento $a) => [
                'paciente' => $a->paciente->nome,
                'data' => $a->data_hora,
                'procedimento' => $a->procedimento?->nome ?? 'Sem procedimento',
                'profissional' => $a->profissional?->name ?? 'Sem profissional',
                'situacao' => $a->status->getLabel(),
                'whatsapp' => $a->paciente->linkWhatsapp(),
            ])->toBase();
        $linhas = Dados::buscar($linhas, $colunas, $f->busca);

        return new Dados($colunas, $linhas, [
            ['Faltas', (string) $linhas->where('situacao', StatusAtendimento::Faltou->getLabel())->count()],
            ['Cancelamentos', (string) $linhas->where('situacao', StatusAtendimento::Cancelado->getLabel())->count()],
            // A busca olha só as faltas: comparar com a agenda inteira daria um número errado.
            ...(trim($f->busca) === '' ? [['Da agenda do período', ($marcados ? (int) round($linhas->count() * 100 / $marcados) : 0).'%']] : []),
        ]);
    }
}
