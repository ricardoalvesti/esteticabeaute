<?php

namespace App\Filament\Clinica\Pages;

use App\Domain\Aplicacao\RostoAnatomico;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Rosto usado nos mapas de aplicação novos. Só o administrador acessa. */
class ConfiguracaoMapa extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFaceSmile;

    protected static string|UnitEnum|null $navigationGroup = 'Administração';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Configurar mapa';

    protected static ?string $title = 'Configurar mapa de aplicação';

    protected static ?string $slug = 'configurar-mapa';

    protected string $view = 'filament.pages.configuracao-mapa';

    public string $rosto = 'foto';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->ehAdmin();
    }

    public function mount(): void
    {
        $this->rosto = RostoAnatomico::rostoValido(auth()->user()->conta->mapa_rosto);
    }

    public function salvar(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->rosto = RostoAnatomico::rostoValido($this->rosto);
        auth()->user()->conta->update(['mapa_rosto' => $this->rosto]);

        Notification::make()->title('Configuração salva')->success()->send();
    }
}
