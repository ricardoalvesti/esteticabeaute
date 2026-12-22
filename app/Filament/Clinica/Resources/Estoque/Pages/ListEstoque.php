<?php

namespace App\Filament\Clinica\Resources\Estoque\Pages;

use App\Domain\Estoque\EstoqueFluxo;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Domain\Produtos\Models\Produto;
use App\Filament\Clinica\Resources\Estoque\EstoqueResource;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListEstoque extends ListRecords
{
    protected static string $resource = EstoqueResource::class;

    protected static ?string $title = 'Estoque';

    protected function getHeaderActions(): array
    {
        $admin = fn () => PermissoesFinanceiro::administra(auth()->user());

        return [
            Action::make('configurar')->label('Configurar')->icon(Heroicon::OutlinedCog6Tooth)->outlined()
                ->visible($admin)->authorize($admin)
                ->modalHeading('Controle de estoque')->modalSubmitActionLabel('Salvar')
                ->fillForm(fn () => [
                    'ligado' => EstoqueFluxo::ligado(),
                    'produtos' => Produto::whereNotNull('controla_estoque_desde')->pluck('id')->all(),
                ])
                ->schema([
                    Toggle::make('ligado')->label('Controlar o estoque')->live()
                        ->helperText('Ligado, as compras somam e as aplicações e vendas descontam sozinhas. Nada é bloqueado por falta de saldo.'),
                    CheckboxList::make('produtos')->label('Quais produtos')->bulkToggleable()->searchable()
                        ->visible(fn (Get $get) => (bool) $get('ligado'))
                        ->options(fn () => Produto::query()->with('marca')->where(fn ($query) => $query->where('ativo', true)->orWhereNotNull('controla_estoque_desde'))->orderBy('descricao')->get()->mapWithKeys(fn (Produto $p) => [$p->id => $p->rotulo()]))
                        ->helperText('Conta a partir de hoje. Depois, toque em "Contar" para informar o que já há na prateleira.'),
                ])
                ->action(function (array $data): void {
                    EstoqueFluxo::configurar((bool) $data['ligado'], $data['produtos'] ?? []);
                    Notification::make()->title($data['ligado'] ? 'Controle de estoque ligado' : 'Controle de estoque desligado')->success()->send();
                    $this->redirect(EstoqueResource::getUrl('index'));
                }),
        ];
    }

    public function getTabs(): array
    {
        return EstoqueFluxo::ligado() ? [
            'todos' => Tab::make('Todos'),
            'vencendo' => Tab::make('Vencendo')->modifyQueryUsing(fn (Builder $query) => $query->whereHas('lotes', fn ($query) => $query->aVencer())),
            'baixo' => Tab::make('Estoque baixo')->modifyQueryUsing(fn (Builder $query) => $query->comEstoqueBaixo()),
        ] : [];
    }
}
