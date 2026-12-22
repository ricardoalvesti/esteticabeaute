<?php

namespace App\Filament\Clinica\Resources\Fiscal\Pages;

use App\Domain\Fiscal\Models\NotaFiscal;
use App\Domain\Fiscal\SituacaoNota;
use App\Filament\Clinica\Resources\Fiscal\NotaFiscalResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListNotasFiscais extends ListRecords
{
    protected static string $resource = NotaFiscalResource::class;

    protected static ?string $title = 'Notas fiscais';

    public function getTabs(): array
    {
        $aba = fn (string $nome, SituacaoNota ...$situacoes) => Tab::make($nome)
            ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('situacao', $situacoes));

        return [
            'todas' => Tab::make('Todas'),
            'pendentes' => $aba('Pendentes', SituacaoNota::Pendente, SituacaoNota::Enviando),
            'autorizadas' => $aba('Autorizadas', SituacaoNota::Autorizada),
            'rejeitadas' => $aba('Rejeitadas', SituacaoNota::Rejeitada)
                ->badge(NotaFiscal::where('situacao', SituacaoNota::Rejeitada)->count() ?: null)->badgeColor('danger'),
            'canceladas' => $aba('Canceladas', SituacaoNota::Cancelada),
        ];
    }
}
