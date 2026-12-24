<?php

namespace App\Filament\Clinica\Concerns;

use App\Filament\Clinica\Pages\ConfiguracaoAgenda;
use App\Filament\Clinica\Pages\ConfiguracaoFichas;
use App\Filament\Clinica\Pages\ConfiguracaoFiscal;
use App\Filament\Clinica\Pages\ConfiguracaoLembretes;
use App\Filament\Clinica\Pages\Configuracoes;
use App\Filament\Clinica\Resources\Financeiro\FormaPagamentoResource;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Enums\SubNavigationPosition;

/** Lista ao lado, comum a todas as telas de configuração. No menu, só "Configurações" aparece. */
trait EmConfiguracoes
{
    /** Tela => nome na lista, por assunto. Uma configuração nova entra aqui. */
    public static function telasDeConfiguracao(): array
    {
        return [
            'Clínica' => [Configuracoes::class => 'Logo da clínica'],
            'Atendimento' => [ConfiguracaoAgenda::class => 'Agenda', ConfiguracaoFichas::class => 'Fichas', ConfiguracaoLembretes::class => 'Lembretes'],
            'Financeiro' => [FormaPagamentoResource::class => 'Formas de pagamento', ConfiguracaoFiscal::class => 'Notas fiscais'],
        ];
    }

    public function getSubNavigation(): array
    {
        $atual = method_exists(static::class, 'getResource') ? static::getResource() : static::class;

        return collect(self::telasDeConfiguracao())
            ->map(fn (array $telas, string $assunto) => NavigationGroup::make($assunto)->collapsible(false)->items(
                collect($telas)->filter(fn (string $nome, string $tela) => $tela::canAccess())
                    ->map(fn (string $nome, string $tela) => NavigationItem::make($nome)->icon($tela::getNavigationIcon())->url($tela::getUrl())->isActiveWhen(fn () => $tela === $atual))
                    ->values()->all()
            ))
            ->filter(fn (NavigationGroup $grupo) => $grupo->getItems() !== [])
            ->values()->all();
    }

    public static function getSubNavigationPosition(): SubNavigationPosition
    {
        return SubNavigationPosition::Start;
    }
}
