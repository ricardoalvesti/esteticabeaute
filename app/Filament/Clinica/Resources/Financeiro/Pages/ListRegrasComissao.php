<?php

namespace App\Filament\Clinica\Resources\Financeiro\Pages;

use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use App\Filament\Clinica\Resources\Financeiro\RegraComissaoResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListRegrasComissao extends ListRecords
{
    protected static string $resource = RegraComissaoResource::class;

    protected static ?string $title = 'Regras de comissão';

    protected function getHeaderActions(): array
    {
        $conta = fn () => Conta::findOrFail(app(ContaAtual::class)->exigir());

        return [
            Action::make('comoPagar')->label('Como pagar')->icon(Heroicon::OutlinedCog6Tooth)->outlined()
                ->modalDescription('Vale para as vendas feitas daqui em diante.')
                ->fillForm(fn () => [
                    'no_recebimento' => (int) $conta()->comissao_no_recebimento,
                    'desconta_taxa' => (bool) $conta()->comissao_desconta_taxa,
                    'desconta_custo' => (bool) $conta()->comissao_desconta_custo,
                ])
                ->schema([
                    ToggleButtons::make('no_recebimento')->label('A comissão libera')->options([1 => 'Quando o paciente paga', 0 => 'Quando é realizado'])->inline()->required(),
                    Toggle::make('desconta_taxa')->label('Descontar a taxa da maquininha'),
                    Toggle::make('desconta_custo')->label('Descontar o custo cadastrado'),
                ])
                ->action(function (array $data) use ($conta): void {
                    abort_unless(RegraComissaoResource::canAccess(), 403);
                    $conta()->update([
                        'comissao_no_recebimento' => (bool) $data['no_recebimento'],
                        'comissao_desconta_taxa' => (bool) $data['desconta_taxa'],
                        'comissao_desconta_custo' => (bool) $data['desconta_custo'],
                    ]);
                    Notification::make()->title('Pronto')->success()->send();
                }),
            CreateAction::make()->label('Nova regra')->icon('heroicon-o-plus'),
        ];
    }
}
