<?php

namespace App\Filament\Clinica\Resources\Fichas\Concerns;

use App\Domain\Fichas\Exceptions\FichaInvalida;
use App\Domain\Fichas\Exceptions\FichaTravada;
use App\Domain\Fichas\FichaFluxo;
use App\Domain\Fichas\PermissoesFicha;
use App\Domain\Fichas\StatusFicha;
use App\Domain\Fichas\TipoPlano;
use Filament\Actions\Action;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/** Botões "Adicionar mapa" e "Remover mapa" das telas da ficha. */
trait GerenciaMapa
{
    public function podeMexerNoMapa(): bool
    {
        return PermissoesFicha::aplica(auth()->user()) && ! $this->ficha()->trashed()
            && in_array($this->ficha()->status, [StatusFicha::Rascunho, StatusFicha::Assinada], true);
    }

    public function adicionarMapaAction(): Action
    {
        // Modelo "Sem plano" não tem unidade: é a única pergunta.
        $pedeUnidade = fn (): bool => $this->ficha()->tipoPlano() === TipoPlano::Nenhum;

        return Action::make('adicionarMapa')->label('Adicionar mapa de aplicação')->icon(Heroicon::OutlinedPlusCircle)
            ->visible(fn () => $this->podeMexerNoMapa() && ! $this->ficha()->usaMapa())
            ->modalHidden(fn () => ! $pedeUnidade())
            ->modalHeading('Adicionar mapa de aplicação')
            ->modalSubmitActionLabel('Adicionar')
            ->schema(fn () => $pedeUnidade() ? [
                ToggleButtons::make('unidade')->label('Em que unidade?')->options(['U' => 'Unidades (U)', 'mL' => 'Volume (mL)'])->inline()->default('U')->required(),
            ] : [])
            ->action(fn (array $data) => $this->mexerNoMapa(fn () => FichaFluxo::adicionarMapa($this->ficha(), auth()->user(), $data['unidade'] ?? null)));
    }

    public function removerMapaAction(): Action
    {
        return Action::make('removerMapa')->label('Remover mapa desta ficha')->link()->color('gray')
            ->visible(fn () => $this->podeMexerNoMapa() && $this->ficha()->usaMapa())
            ->action(function (): void {
                // Pontos marcados na tela e ainda não salvos também contam.
                if (! empty($this->data['pontos'] ?? null) || ! empty($this->data['tracos'] ?? null)) {
                    Notification::make()->title('Para remover o mapa, apague antes os pontos e o desenho.')->warning()->send();

                    return;
                }

                $this->mexerNoMapa(fn () => FichaFluxo::removerMapa($this->ficha(), auth()->user()));
            });
    }

    private function mexerNoMapa(callable $acao): void
    {
        try {
            $this->record = $acao();
        } catch (FichaInvalida|FichaTravada $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }
}
