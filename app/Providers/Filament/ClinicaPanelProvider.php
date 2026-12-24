<?php

namespace App\Providers\Filament;

use App\Filament\Auth\Entrar;
use App\Filament\Auth\PedirNovaSenha;
use App\Filament\Clinica\Pages\Inicio;
use App\Http\Middleware\DefinirContaAtual;
use App\Http\Middleware\TravaTelaDoPaciente;
use App\Support\Paleta;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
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

/** Painel da clínica (profissionais, recepção e gestão). As telas ficam na raiz do endereço; o "/" é a página pública. */
class ClinicaPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('clinica')
            ->path('')
            ->homeUrl(fn () => Inicio::getUrl())
            ->login(Entrar::class)
            ->passwordReset(PedirNovaSenha::class)
            ->profile()
            ->brandName('Harmonisys')
            ->brandLogo(fn () => view('filament.hooks.marca'))
            ->brandLogoHeight('2.5rem')
            ->favicon(asset('img/favicon.svg').'?v=4')
            ->colors(Paleta::filament())
            ->font('Figtree')
            ->viteTheme('resources/css/filament/theme.css')
            ->darkMode(true)
            ->maxContentWidth(Width::Full)
            // Véu: no computador, o menu é a barra flutuante (hook menu-flutuante); a lateral fica só para o celular.
            ->topNavigation()
            ->spa()
            ->globalSearchKeyBindings(['ctrl+k', 'command+k'])
            ->navigationGroups([
                NavigationGroup::make('Atendimento'),
                NavigationGroup::make('Financeiro'),
                NavigationGroup::make('Cadastros'),
                NavigationGroup::make('Administração')->collapsed(),
            ])
            ->renderHook(PanelsRenderHook::HEAD_START, fn () => view('partials.aba'))
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.hooks.icone-celular'))
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn () => view('filament.hooks.rodape-menu'))
            ->renderHook(PanelsRenderHook::FOOTER, fn () => view('filament.hooks.versao-pagina'))
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('filament.hooks.menu-flutuante'))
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
