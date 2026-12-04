<?php

namespace App\Filament\Clinica\Pages;

use App\Domain\Aplicacao\Diluicao;
use App\Domain\Aplicacao\TipoDiluicao;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Conta rápida de diluição: frasco, diluente e dose. Não guarda nada e não sugere valores. */
class CalculadoraDiluicao extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static string|UnitEnum|null $navigationGroup = 'Atendimento';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Calculadora de diluição';

    protected static ?string $title = 'Calculadora de diluição';

    protected static ?string $slug = 'calculadora-de-diluicao';

    protected string $view = 'filament.pages.calculadora-diluicao';

    public string $tipo = 'seca';

    public string $frasco = '';

    public string $diluente = '';

    public string $dose = '';

    public function escolherTipo(string $tipo): void
    {
        if (TipoDiluicao::tryFrom($tipo)) {
            $this->tipo = $tipo;
            $this->preencherDiluente();
        }
    }

    public function escolher(string $campo, string $valor): void
    {
        if ($campo === 'frasco') {
            $this->frasco = $valor;
            $this->updatedFrasco();
        } elseif ($campo === 'diluente') {
            $this->diluente = $valor;
            $this->updatedDiluente();
        }
    }

    public function updatedFrasco(): void
    {
        $this->preencherDiluente();
    }

    /** Um ajuste manual que bate com um tipo passa a selecioná-lo. */
    public function updatedDiluente(): void
    {
        $identificado = TipoDiluicao::identificar(Diluicao::numero($this->frasco), Diluicao::numero($this->diluente));
        $this->tipo = $identificado?->value ?? $this->tipo;
    }

    public function limpar(): void
    {
        $this->frasco = $this->diluente = $this->dose = '';
        $this->tipo = TipoDiluicao::Seca->value;
    }

    /** Tipo destacado na tela; null quando o diluente está fora do padrão. */
    public function getTipoDestacadoProperty(): ?TipoDiluicao
    {
        $d = $this->diluicao;

        return $d
            ? TipoDiluicao::identificar($d->frascoUnidades, $d->diluenteMl)
            : TipoDiluicao::tryFrom($this->tipo);
    }

    private function preencherDiluente(): void
    {
        $frasco = Diluicao::numero($this->frasco);
        $tipo = TipoDiluicao::tryFrom($this->tipo) ?? TipoDiluicao::Seca;

        // Sem separador de milhar: o campo é lido de volta como número.
        $this->diluente = $frasco > 0
            ? rtrim(rtrim(number_format($tipo->diluenteMl($frasco), 2, ',', ''), '0'), ',')
            : '';
    }

    public function getDiluicaoProperty(): ?Diluicao
    {
        return Diluicao::tente($this->frasco, $this->diluente);
    }

    public function getDoseNumeroProperty(): float
    {
        return Diluicao::numero($this->dose);
    }
}
