<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use App\Domain\Financeiro\Models\FechamentoComissao;
use App\Domain\Financeiro\Models\RegraComissao;
use App\Domain\Planos\Models\Plano;
use App\Filament\Clinica\Pages\ComissoesDaClinica;
use App\Filament\Clinica\Pages\MinhasComissoes;
use App\Filament\Clinica\Resources\Financeiro\Pages\CreateRegraComissao;
use App\Filament\Clinica\Resources\Financeiro\Pages\ListRegrasComissao;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

require_once __DIR__.'/../ComissaoSupport.php';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-21 15:00'));
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->actingAs($this->user);
    $this->ana = profissional($this->conta);
});

it('cria a regra e escolhe como pagar', function () {
    Livewire::test(CreateRegraComissao::class)->fillForm(['profissional_id' => $this->ana->id, 'tipo_item' => null, 'forma' => 'percentual', 'valor' => '30,00'])
        ->call('create')->assertHasNoFormErrors();
    Livewire::test(ListRegrasComissao::class)->assertSee('30%')->callAction('comoPagar', ['no_recebimento' => 0, 'desconta_taxa' => true, 'desconta_custo' => false]);

    expect(RegraComissao::sole())->valor->toBe('30.00')->profissional_id->toBe($this->ana->id)
        ->and(Conta::find($this->conta->id))->comissao_no_recebimento->toBeFalse()->comissao_desconta_taxa->toBeTrue();
});

it('o administrador vê o total por profissional, fecha e cancela', function () {
    regra();
    venderCom($this->user, $this->ana, 50000);
    $tela = Livewire::test(ComissoesDaClinica::class)->assertSee($this->ana->name)->assertSee('R$ 50,00')
        ->callAction('fechar', ['vencimento' => '2027-01-05'], ['profissional' => $this->ana->id])->assertHasNoActionErrors();

    $f = FechamentoComissao::sole();
    expect($f->total)->toBe('50.00');
    $tela->assertSee('Nada a pagar')->callAction('cancelar', ['motivo' => 'Engano'], ['fechamento' => $f->id]);
    expect($f->fresh()->cancelado_em)->not->toBeNull();
});

it('o profissional vê só as próprias, sem base nem custo', function () {
    regra();
    $bia = profissional($this->conta);
    venderCom($this->user, $this->ana, 50000);
    venderCom($this->user, $bia, 77700);
    fechar($this->user, $bia);

    $this->actingAs($this->ana);
    Livewire::test(MinhasComissoes::class)->assertSee('R$ 50,00')->assertDontSee('R$ 77,70')->assertDontSee('R$ 500,00')->assertDontSee($bia->name);
    $this->get('/minhas-comissoes')->assertOk();
    $this->get('/comissoes')->assertForbidden();
    $this->get('/regras-de-comissao')->assertForbidden();
});

it('quem não pode, não abre', function (PapelUsuario $papel) {
    $this->actingAs(criarUsuario($this->conta, $papel));

    foreach (['/comissoes', '/regras-de-comissao'] as $url) {
        $this->get($url)->assertForbidden();
    }
    if ($papel === PapelUsuario::Recepcao) {
        $this->get('/minhas-comissoes')->assertForbidden();
    }
})->with([PapelUsuario::Recepcao, PapelUsuario::Profissional]);

it('plano sem financeiro não abre', function () {
    $this->conta->update(['plano_id' => Plano::create(['nome' => 'Sem', 'preco_mensal' => 0, 'modulo_financeiro' => false])->id]);
    $this->actingAs($this->user->fresh());

    $this->get('/comissoes')->assertForbidden();
    // Trocar de usuário entre duas requisições derruba a sessão no teste; a regra é a mesma do endereço.
    $this->actingAs($this->ana->fresh());
    expect(MinhasComissoes::canAccess())->toBeFalse();
});
