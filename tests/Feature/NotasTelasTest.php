<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Contas\ContaAtual;
use App\Domain\Fiscal\Models\NotaFiscal;
use App\Domain\Fiscal\SituacaoNota;
use App\Domain\Planos\Models\Plano;
use App\Filament\Clinica\Resources\Financeiro\Pages\ViewVenda;
use App\Filament\Clinica\Resources\Fiscal\NotaFiscalResource;
use App\Filament\Clinica\Resources\Fiscal\Pages\ListNotasFiscais;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

require_once __DIR__.'/../FiscalSupport.php';

beforeEach(function () {
    Storage::fake('docs');
    Http::fake(['*' => Http::response('%PDF')]);
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->actingAs($this->user);
});

it('emite pela venda e depois o botão some', function () {
    configurarFiscal();
    $venda = venderMisto($this->user);

    Livewire::test(ViewVenda::class, ['record' => $venda->id])->assertActionVisible('emitirNota')
        ->mountAction('emitirNota')->assertMountedActionModalSee('sem identificação')->callMountedAction()->assertNotified('Nota enviada para emissão');

    expect(NotaFiscal::where('situacao', SituacaoNota::Autorizada)->count())->toBe(2);
    Livewire::test(ViewVenda::class, ['record' => $venda->id])->assertActionHidden('emitirNota')->assertSee('NFS-e 1 · Autorizada');
});

it('mostra o que falta com o atalho para preencher', function () {
    $venda = venderMisto($this->user);

    Livewire::test(ViewVenda::class, ['record' => $venda->id])->mountAction('emitirNota')
        ->assertMountedActionModalSee(['Na configuração fiscal, falta', '/configuracao-fiscal']);
    expect(NotaFiscal::count())->toBe(0);
});

it('baixa PDF e XML; recepção não cancela; outra clínica não acha', function () {
    configurarFiscal();
    $nota = emitir($this->user, venderMisto($this->user));
    $recepcao = criarUsuario($this->conta, PapelUsuario::Recepcao);
    $this->actingAs($recepcao);

    Livewire::test(ListNotasFiscais::class)->assertCanSeeTableRecords([$nota])->assertTableActionHidden('cancelar', $nota);
    $this->get(route('notas.pdf', $nota->id))->assertOk();
    $this->get(route('notas.xml', $nota->id))->assertOk()->assertDownload('nfse-1.xml');
    Http::assertSent(fn ($r) => str_contains($r->body(), 'SEM VALOR FISCAL'));

    $outra = criarConta('Outra');
    $this->actingAs(criarUsuario($outra));
    $this->get(route('notas.xml', $nota->id))->assertNotFound();
});

it('o administrador cancela com motivo', function () {
    configurarFiscal();
    $nota = emitir($this->user, venderMisto($this->user));

    Livewire::test(ListNotasFiscais::class)->callTableAction('cancelar', $nota, ['motivo' => 'Valor digitado errado na venda']);
    expect($nota->fresh()->situacao)->toBe(SituacaoNota::Cancelada);
});

it('sem o módulo financeiro não há notas', function () {
    $plano = Plano::create(['nome' => 'Sem financeiro', 'preco_mensal' => 0, 'modulo_financeiro' => false]);
    $this->conta->update(['plano_id' => $plano->id]);

    expect(NotaFiscalResource::canAccess())->toBeFalse();
    $this->get('/notas-fiscais')->assertForbidden();
});
