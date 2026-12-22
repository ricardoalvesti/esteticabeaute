<?php

namespace App\Providers\Filament;

use App\Http\Middleware\DefinirContaAtual;
use App\Http\Middleware\TravaTelaDoPaciente;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/** Painel da clínica (profissionais, recepção e gestão), na raiz do sistema. */
class ClinicaPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('clinica')
            ->path('')
            ->login()
            ->profile()
            ->brandName('E&S - Estética e Saúde')
            ->brandLogo(fn () => view('filament.hooks.marca'))
            ->brandLogoHeight('2.5rem')
            ->favicon(asset('img/logo.svg'))
            ->colors([
                'primary' => Color::hex('#2a7c71'),   // Sálvia: saúde, calma, confiança
                'accent' => Color::hex('#c13d5c'),    // Rosé: estética, cuidado, acolhimento
                'gray' => Color::hex('#6b7068'),      // Areia esverdeada
                'danger' => Color::Red,
                'warning' => Color::Amber,
                'success' => Color::Emerald,
                'info' => Color::Sky,
            ])
            ->font('Plus Jakarta Sans')
            ->viteTheme('resources/css/filament/theme.css')
            ->darkMode(true)
            ->maxContentWidth(Width::Full)
            ->sidebarCollapsibleOnDesktop()
            ->spa()
            ->globalSearchKeyBindings(['ctrl+k', 'command+k'])
            ->navigationGroups([
                NavigationGroup::make('Atendimento'),
                NavigationGroup::make('Financeiro'),
                NavigationGroup::make('Cadastros'),
                NavigationGroup::make('Administração')->collapsed(),
            ])
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn () => view('filament.hooks.rodape-menu'))
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('filament.hooks.navegacao-movel'))
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('filament.hooks.datas-digitaveis'))
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE, fn () => view('filament.hooks.aviso-acesso'))
            ->renderHook(PanelsRenderHook::SIMPLE_LAYOUT_START, fn () => view('filament.hooks.login-hero'))
            ->renderHook(PanelsRenderHook::SIMPLE_LAYOUT_END, fn () => view('filament.hooks.login-rodape'))
            ->discoverResources(in: app_path('Filament/Clinica/Resources'), for: 'App\\Filament\\Clinica\\Resources')
            ->discoverPages(in: app_path('Filament/Clinica/Pages'), for: 'App\\Filament\\Clinica\\Pages')
            ->discoverWidgets(in: app_path('Filament/Clinica/Widgets'), for: 'App\\Filament\\Clinica\\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                DefinirContaAtual::class,
                TravaTelaDoPaciente::class,
            ], isPersistent: true);
    }
}
