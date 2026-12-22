<?php

namespace App\Filament\Clinica\Pages;

use App\Domain\Financeiro\Comissoes;
use App\Domain\Financeiro\Models\FechamentoComissao;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Support\Fuso;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** O profissional vê o que tem a receber, sem preço de custo nem base de cálculo. */
class MinhasComissoes extends Page
{
    protected string $view = 'filament.pages.minhas-comissoes';

    protected static ?string $slug = 'minhas-comissoes';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Financeiro';

    protected static ?int $navigationSort = 7;

    protected static ?string $navigationLabel = 'Minhas comissões';

    protected static ?string $title = 'Minhas comissões';

    public static function canAccess(): bool
    {
        return PermissoesFinanceiro::ganhaComissao(auth()->user());
    }

    protected function getViewData(): array
    {
        $id = auth()->id();

        return [
            'pendentes' => Comissoes::pendentes(Fuso::hoje(), $id),
            'fechamentos' => FechamentoComissao::query()->where('profissional_id', $id)->whereNull('cancelado_em')->with(['despesa', 'comissoes'])->latest('id')->limit(30)->get(),
        ];
    }
}
