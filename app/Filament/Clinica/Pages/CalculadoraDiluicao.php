<?php

namespace App\Filament\Clinica\Pages;

use App\Domain\Aplicacao\Diluicao;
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

    public string $frasco = '';

    public string $diluente = '';

    public string $dose = '';

    public function escolher(string $campo, string $valor): void
    {
        if (in_array($campo, ['frasco', 'diluente'], true)) {
            $this->{$campo} = $valor;
        }
    }

    public function limpar(): void
    {
        $this->frasco = $this->diluente = $this->dose = '';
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
