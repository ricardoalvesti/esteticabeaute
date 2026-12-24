<?php

use App\Http\Controllers\ExamesController;
use App\Http\Controllers\FichasController;
use App\Http\Controllers\FotoPacienteController;
use App\Http\Controllers\LembretesController;
use App\Http\Controllers\MapasAplicacaoController;
use App\Http\Controllers\NotasController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\SiteController;
use App\Http\Middleware\DefinirContaAtual;
use App\Http\Middleware\PortalAutenticado;
use App\Http\Middleware\TravaTelaDoPaciente;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// Página inicial pública, para todo mundo: quem é cliente toca em "Entrar". Sem sessão, o visitante não recebe cookies.
Route::withoutMiddleware([EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, ShareErrorsFromSession::class, ValidateCsrfToken::class])->group(function () {
    Route::get('/', [SiteController::class, 'inicio'])->name('site.inicio');
    Route::get('/robots.txt', [SiteController::class, 'robots'])->name('site.robots');
    Route::get('/sitemap.xml', [SiteController::class, 'sitemap'])->name('site.sitemap');
});

// É para cá que o Filament manda depois do login. Sem esta rota com este nome ele usaria "/", que é a página pública.
Route::redirect('/entrar', '/inicio')->name('filament.clinica.home');

// As telas da equipe ficam a cargo dos painéis Filament (clínica na raiz, começando em "/inicio", e plataforma em "/plataforma").
// Abaixo, só documentos (PDF e arquivos) da clínica, sempre com login e clínica ativa.
Route::middleware(['auth:web', DefinirContaAtual::class, TravaTelaDoPaciente::class])->group(function () {
    Route::post('/fichas/{id}/devolver', [FichasController::class, 'destravar'])->middleware('throttle:10,1')->name('fichas.destravar');
    Route::get('/solicitacoes-de-exames/{id}/pdf', [ExamesController::class, 'pdf'])->name('solicitacoes-exame.pdf');
    Route::get('/notas/{id}/pdf', [NotasController::class, 'pdf'])->name('notas.pdf');
    Route::get('/notas/{id}/xml', [NotasController::class, 'xml'])->name('notas.xml');
    Route::get('/lembretes/{id}/whatsapp', [LembretesController::class, 'whatsapp'])->name('lembretes.whatsapp');
    Route::get('/suplementacao/{id}/pdf', [ExamesController::class, 'suplementacaoPdf'])->name('suplementacao.pdf');
    Route::get('/mapas-de-aplicacao/{id}/pdf', [MapasAplicacaoController::class, 'pdf'])->name('mapas-aplicacao.pdf');
    Route::get('/resultados-de-exames/{id}/arquivo', [ExamesController::class, 'arquivo'])->name('resultados-exame.arquivo');
    Route::get('/fichas/{id}/termo-do-paciente', [FichasController::class, 'termo'])->name('fichas.termo');
    Route::post('/fichas/{id}/termo-do-paciente', [FichasController::class, 'assinar'])->middleware('throttle:30,1')->name('fichas.assinar');
    Route::get('/fichas/{id}/revogar', [FichasController::class, 'revogacao'])->name('fichas.revogacao');
    Route::post('/fichas/{id}/revogar', [FichasController::class, 'revogar'])->middleware('throttle:30,1')->name('fichas.revogar');
    Route::get('/fichas/{id}/mapas/{mapa}/etiquetas/{n}', [FichasController::class, 'etiqueta'])->name('fichas.etiqueta');
    Route::get('/fichas/{id}/imagem', [FichasController::class, 'imagem'])->name('fichas.imagem');
    Route::get('/fichas/{id}/pdf', [FichasController::class, 'pdf'])->name('fichas.pdf');
    Route::get('/fichas/{id}/devolver', [FichasController::class, 'devolver'])->name('fichas.devolver');
    Route::get('/pacientes/{id}/foto', [FotoPacienteController::class, 'ver'])->name('pacientes.foto');
    Route::post('/pacientes/{id}/foto', [FotoPacienteController::class, 'salvar'])->middleware('throttle:30,1')->name('pacientes.foto.salvar');
    Route::delete('/pacientes/{id}/foto', [FotoPacienteController::class, 'remover'])->name('pacientes.foto.remover');
});

// Portal do paciente: acesso por link seguro (sem senha). A entrada tem limite de tentativas.
Route::get('/p/{token}', [PortalController::class, 'entrar'])->middleware('throttle:20,1')->name('portal.entrar');
Route::get('/portal/link-indisponivel', [PortalController::class, 'invalido'])->name('portal.invalido');

Route::middleware(PortalAutenticado::class)->prefix('portal')->group(function () {
    Route::get('/', [PortalController::class, 'inicio'])->name('portal.inicio');
    Route::post('/atendimentos/{id}/confirmar', [PortalController::class, 'confirmar'])->name('portal.confirmar');
    Route::post('/atendimentos/{id}/remarcar', [PortalController::class, 'remarcar'])->name('portal.remarcar');
    Route::post('/exames', [PortalController::class, 'enviarExame'])->middleware('throttle:10,60')->name('portal.exame');
    Route::get('/foto', [PortalController::class, 'foto'])->name('portal.foto');
    Route::post('/sair', [PortalController::class, 'sair'])->name('portal.sair');
});
