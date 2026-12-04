<?php

namespace App\Filament\Clinica\Pages;

use App\Domain\Aplicacao\Diluicao;
use App\Domain\Aplicacao\TipoDiluicao;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Locked;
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

    private const FATOR_DYSPORT = '2.5';

    /** 'padrao' (Botox, Botulift, Xeomin) ou 'dysport' (unidades Speywood). */
    #[Locked]
    public string $produto = 'padrao';

    /** Só vale para o Dysport: '2.5' ou '3'. */
    #[Locked]
    public string $fator = self::FATOR_DYSPORT;

    public string $tipo = 'seca';

    public string $frasco = '';

    public string $diluente = '';

    public string $dose = '';

    /** Trocar de produto esvazia a conta: as unidades de um não valem no outro. */
    public function escolherProduto(string $produto): void
    {
        if (in_array($produto, ['padrao', 'dysport'], true) && $produto !== $this->produto) {
            $this->produto = $produto;
            $this->fator = self::FATOR_DYSPORT;
            $this->frasco = $this->diluente = $this->dose = '';
        }
    }

    public function escolherFator(string $fator): void
    {
        if ($this->produto === 'dysport' && in_array($fator, ['2.5', '3'], true)) {
            $this->fator = $fator;
            $this->preencherDiluente();
        }
    }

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
        $identificado = TipoDiluicao::identificar($this->unidadesConvertidas(), Diluicao::numero($this->diluente));
        $this->tipo = $identificado?->value ?? $this->tipo;
    }

    public function limpar(): void
    {
        $this->frasco = $this->diluente = $this->dose = '';
        $this->tipo = TipoDiluicao::Seca->value;
        $this->produto = 'padrao';
        $this->fator = self::FATOR_DYSPORT;
    }

    /** Tipo destacado na tela; null quando o diluente está fora do padrão. */
    public function getTipoDestacadoProperty(): ?TipoDiluicao
    {
        $d = $this->diluicao;

        return $d
            ? TipoDiluicao::identificar($this->unidadesConvertidas(), $d->diluenteMl)
            : TipoDiluicao::tryFrom($this->tipo);
    }

    /** Diluente de um tipo para o frasco atual, já considerando o produto. */
    public function diluentePadraoMl(TipoDiluicao $tipo): float
    {
        return $tipo->diluenteMl($this->unidadesConvertidas());
    }

    /** Unidades do frasco na base da regra seca/molhada; no Dysport, divididas pelo fator. */
    private function unidadesConvertidas(): float
    {
        $frasco = Diluicao::numero($this->frasco);

        return $this->produto === 'dysport' ? $frasco / (float) $this->fator : $frasco;
    }

    private function preencherDiluente(): void
    {
        $frasco = $this->unidadesConvertidas();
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
