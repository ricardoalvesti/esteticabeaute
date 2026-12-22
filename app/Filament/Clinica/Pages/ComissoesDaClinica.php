<?php

namespace App\Filament\Clinica\Pages;

use App\Domain\Contas\ContaAtual;
use App\Domain\Financeiro\ComissaoFluxo;
use App\Domain\Financeiro\Comissoes;
use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Domain\Financeiro\Models\FechamentoComissao;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Models\User;
use App\Support\Dinheiro;
use App\Support\Fuso;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use UnitEnum;

/** O que há a pagar a cada profissional e o que já foi fechado. Só o administrador. */
class ComissoesDaClinica extends Page
{
    protected string $view = 'filament.pages.comissoes';

    protected static ?string $slug = 'comissoes';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Financeiro';

    protected static ?int $navigationSort = 7;

    protected static ?string $navigationLabel = 'Comissões';

    protected static ?string $title = 'Comissões';

    public string $ate = '';

    public static function canAccess(): bool
    {
        return PermissoesFinanceiro::administra(auth()->user());
    }

    public function mount(): void
    {
        $this->ate = Fuso::hoje()->toDateString();
    }

    /** O que veio da tela, sem confiar no formato; nunca no futuro. */
    private function dia(): Carbon
    {
        $dia = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->ate) ? Carbon::createFromFormat('!Y-m-d', $this->ate) : null;

        return $dia && $dia->toDateString() <= Fuso::hoje()->toDateString() ? $dia : Fuso::hoje();
    }

    protected function getViewData(): array
    {
        $pendentes = Comissoes::pendentes($this->dia())->groupBy('profissional_id');

        return [
            'pendentes' => $pendentes,
            'nomes' => User::query()->where('conta_id', app(ContaAtual::class)->id())->whereKey($pendentes->keys())->pluck('name', 'id'),
            'semProfissional' => Comissoes::semProfissional(),
            'fechamentos' => FechamentoComissao::query()->with(['profissional', 'despesa', 'comissoes'])->latest('id')->limit(30)->get(),
        ];
    }

    public function fecharAction(): Action
    {
        return Action::make('fechar')->label('Fechar')->button()
            ->modalHeading('Fechar comissão')
            ->modalDescription(function (array $arguments): string {
                $nome = User::query()->where('conta_id', app(ContaAtual::class)->id())->findOrFail($arguments['profissional'])->name;
                $valor = Comissoes::pendentes($this->dia(), (int) $arguments['profissional'])->sum('valor');

                return Dinheiro::formatar($valor)." para {$nome}, até {$this->dia()->format('d/m/Y')}. Cria a conta em A pagar.";
            })->modalSubmitActionLabel('Fechar comissão')
            ->schema([
                Hidden::make('chave')->default(fn () => (string) Str::uuid()),
                DatePicker::make('vencimento')->label('Vencimento da conta')->native(false)->displayFormat('d/m/Y')->required()->default(fn () => Fuso::hoje()),
            ])
            ->action(fn (array $data, array $arguments, Action $action) => $this->tentar($action, 'Comissão fechada', fn () => ComissaoFluxo::fechar(
                $data['chave'] ?? (string) Str::uuid(),
                User::query()->where('conta_id', app(ContaAtual::class)->id())->findOrFail($arguments['profissional']),
                $this->dia(), Carbon::parse($data['vencimento']), auth()->user(),
            )));
    }

    public function cancelarAction(): Action
    {
        return Action::make('cancelar')->label('Cancelar')->color('danger')->link()
            ->requiresConfirmation()->modalHeading('Cancelar fechamento')->modalSubmitActionLabel('Cancelar fechamento')->modalCancelActionLabel('Voltar')
            ->schema([TextInput::make('motivo')->label('Motivo')->required()->maxLength(200)])
            ->action(fn (array $data, array $arguments, Action $action) => $this->tentar($action, 'Fechamento cancelado',
                fn () => ComissaoFluxo::cancelar(FechamentoComissao::findOrFail($arguments['fechamento']), auth()->user(), $data['motivo'])));
    }

    private function tentar(Action $action, string $feito, Closure $fazer): void
    {
        abort_unless(self::canAccess(), 403);

        try {
            $fazer();
        } catch (VendaInvalida $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
            $action->halt();
        }

        Notification::make()->title($feito)->success()->send();
    }
}
