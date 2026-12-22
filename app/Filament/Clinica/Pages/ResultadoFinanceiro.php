<?php

namespace App\Filament\Clinica\Pages;

use App\Domain\Financeiro\ExportaResultado;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Domain\Financeiro\Resultado;
use App\Support\Fuso;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use UnitEnum;

/** Quanto entrou, quanto saiu e quanto sobrou no período. Só o administrador. */
class ResultadoFinanceiro extends Page
{
    protected string $view = 'filament.pages.resultado';

    protected static ?string $slug = 'resultado';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Financeiro';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Resultado';

    protected static ?string $title = 'Resultado';

    public string $de = '';

    public string $ate = '';

    public static function canAccess(): bool
    {
        return PermissoesFinanceiro::administra(auth()->user());
    }

    public function mount(): void
    {
        $this->noMes(Fuso::hoje());
    }

    /** Anda um mês para trás ou para a frente, a partir do início do período. */
    public function mes(int $passo): void
    {
        $this->noMes($this->periodo()[0]->startOfMonth()->addMonthsNoOverflow($passo));
    }

    private function noMes(Carbon $dia): void
    {
        $this->de = $dia->copy()->startOfMonth()->toDateString();
        $this->ate = $dia->copy()->endOfMonth()->toDateString();
    }

    /** @return array{Carbon, Carbon} o que veio da tela, sem confiar no formato nem na ordem */
    private function periodo(): array
    {
        $dia = function (string $texto, Carbon $padrao): Carbon {
            $data = preg_match('/^\d{4}-\d{2}-\d{2}$/', $texto) ? Carbon::createFromFormat('!Y-m-d', $texto) : null;

            return $data ?: $padrao;
        };
        // Data apagada ou inválida: vale o mês da outra.
        $de = $dia($this->de, $dia($this->ate, Fuso::hoje())->startOfMonth());
        $ate = $dia($this->ate, $de->copy()->endOfMonth()->startOfDay());

        return $de->lte($ate) ? [$de, $ate] : [$ate, $de];
    }

    private function titulo(Carbon $de, Carbon $ate): string
    {
        $mesInteiro = $de->day === 1 && $ate->isSameDay($de->copy()->endOfMonth());

        return $mesInteiro ? $de->translatedFormat('F \d\e Y') : $de->format('d/m/Y').' a '.$ate->format('d/m/Y');
    }

    protected function getViewData(): array
    {
        [$de, $ate] = $this->periodo();

        return ['r' => Resultado::de($de, $ate), 'periodo' => $this->titulo($de, $ate)];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('csv')->label('Baixar CSV')->icon(Heroicon::OutlinedArrowDownTray)->outlined()
                ->action(function () {
                    abort_unless(self::canAccess(), 403);

                    return ExportaResultado::csv(...$this->periodo());
                }),
        ];
    }
}
