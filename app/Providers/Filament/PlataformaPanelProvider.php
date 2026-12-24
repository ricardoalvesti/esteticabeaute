<?php

namespace App\Providers\Filament;

use App\Filament\Auth\Entrar;
use App\Support\Paleta;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/** Backoffice: painel da equipe do sistema (`/plataforma`) para gerir as clínicas clientes. Guard e tabela próprios. */
class PlataformaPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('plataforma')
            ->path('plataforma')
            ->authGuard('plataforma')
            ->login(Entrar::class)
            ->profile()
            ->brandName('Harmonisys · Plataforma')
            ->brandLogo(fn () => view('filament.hooks.marca', ['nome' => 'Plataforma']))
            ->brandLogoHeight('2.5rem')
            ->favicon(asset('img/favicon.svg').'?v=3')
            ->colors(Paleta::filament())
            ->font('Figtree')
            ->viteTheme('resources/css/filament/theme.css')
            ->darkMode(true)
            ->maxContentWidth(Width::Full)
            // Véu: no computador, o menu é a barra flutuante (hook menu-flutuante); a lateral fica só para o celular.
            ->topNavigation()
            ->spa()
            ->navigationGroups([
                NavigationGroup::make('Clientes'),
                NavigationGroup::make('Comercial'),
            ])
            ->renderHook(PanelsRenderHook::HEAD_START, fn () => view('partials.aba'))
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.hooks.icone-celular'))
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn () => view('filament.hooks.rodape-menu', ['plataforma' => true]))
            ->renderHook(PanelsRenderHook::FOOTER, fn () => view('filament.hooks.versao-pagina', ['plataforma' => true]))
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('filament.hooks.menu-flutuante', ['plataforma' => true]))
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('filament.hooks.datas-digitaveis'))
            ->renderHook(PanelsRenderHook::SIMPLE_LAYOUT_START, fn () => view('filament.hooks.login-hero', ['plataforma' => true]))
            ->renderHook(PanelsRenderHook::SIMPLE_LAYOUT_END, fn () => view('filament.hooks.login-rodape'))
            ->pages([Dashboard::class])
            ->discoverResources(in: app_path('Filament/Plataforma/Resources'), for: 'App\\Filament\\Plataforma\\Resources')
            ->discoverPages(in: app_path('Filament/Plataforma/Pages'), for: 'App\\Filament\\Plataforma\\Pages')
            ->discoverWidgets(in: app_path('Filament/Plataforma/Widgets'), for: 'App\\Filament\\Plataforma\\Widgets')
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
            ], isPersistent: true);
    }
}
