<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Contas\ContaAtual;
use App\Domain\Financeiro\Models\Pacote;
use App\Domain\Financeiro\PacoteFluxo;
use App\Domain\Planos\Models\Plano;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Filament\Clinica\Resources\Financeiro\Pages\CreatePacote;
use App\Filament\Clinica\Resources\Financeiro\Pages\EditPacote;
use App\Filament\Clinica\Resources\Procedimentos\Pages\EditProcedimento;
use App\Support\Fuso;
use Filament\Facades\Filament;
use Livewire\Livewire;

require_once __DIR__.'/../FinanceiroSupport.php';

beforeEach(function () {
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->proc = fn (string $nome, ?string $custo = null) => Procedimento::create(['nome' => $nome, 'custo' => $custo])->id;
});

it('só o administrador cadastra pacotes', function (PapelUsuario $papel, int $status) {
    $this->actingAs(criarUsuario($this->conta, $papel))->get('/pacotes')->assertStatus($status);
})->with([[PapelUsuario::Admin, 200], [PapelUsuario::Recepcao, 403], [PapelUsuario::Profissional, 403]]);

it('plano sem o módulo bloqueia', function () {
    $this->conta->update(['plano_id' => Plano::create(['nome' => 'Sem', 'preco_mensal' => 0, 'modulo_financeiro' => false])->id]);

    $this->actingAs($this->user->fresh())->get('/pacotes')->assertForbidden();
});

it('cadastra com dois procedimentos', function () {
    $this->actingAs($this->user);

    Livewire::test(CreatePacote::class)->fillForm(['nome' => 'Combo', 'preco' => '1.500,00', 'validade_meses' => 12, 'itens' => [
        ['procedimento_id' => ($this->proc)('Limpeza'), 'sessoes' => 10],
        ['procedimento_id' => ($this->proc)('Peeling'), 'sessoes' => 2],
    ]])->call('create')->assertHasNoFormErrors();

    $pacote = Pacote::sole();
    expect($pacote->preco)->toBe('1500.00')->and($pacote->resumo())->toBe('10 x Limpeza, 2 x Peeling');
});

it('recusa cadastro incompleto', function (Closure $itens, ?string $preco) {
    $this->actingAs($this->user);

    Livewire::test(CreatePacote::class)->fillForm(['nome' => 'Combo', 'preco' => $preco, 'itens' => $itens->call($this)])->call('create')->assertHasFormErrors();

    expect(Pacote::count())->toBe(0);
})->with([
    'sem procedimento' => [fn () => [], '100,00'],
    'repetido' => [function () { $p = ($this->proc)('A'); return [['procedimento_id' => $p, 'sessoes' => 1], ['procedimento_id' => $p, 'sessoes' => 2]]; }, '100,00'],
    'zero sessões' => [fn () => [['procedimento_id' => ($this->proc)('A'), 'sessoes' => 0]], '100,00'],
    'sessões demais' => [fn () => [['procedimento_id' => ($this->proc)('A'), 'sessoes' => 101]], '100,00'],
    'sem preço' => [fn () => [['procedimento_id' => ($this->proc)('A'), 'sessoes' => 1]], null],
]);

it('soma o custo, se todos os procedimentos tiverem', function () {
    $pacote = Pacote::create(['nome' => 'Combo', 'preco' => '100.00']);
    $pacote->itens()->create(['procedimento_id' => ($this->proc)('A', '40.00'), 'sessoes' => 10]);
    $pacote->itens()->create(['procedimento_id' => ($this->proc)('B', '25.50'), 'sessoes' => 2]);
    expect($pacote->fresh()->custo)->toBe('451.00');

    $pacote->itens()->create(['procedimento_id' => ($this->proc)('C'), 'sessoes' => 1]);
    expect($pacote->fresh()->custo)->toBeNull();
});

it('procedimento que está em pacote não se exclui', function (bool $soSaldo) {
    $this->actingAs($this->user);
    $saldo = pacoteVendido($this->user);
    $soSaldo && Pacote::sole()->itens()->delete();

    Livewire::test(EditProcedimento::class, ['record' => $saldo->procedimento_id])->callAction('delete')->assertNotified('Este procedimento está em um pacote');

    expect(Procedimento::find($saldo->procedimento_id))->not->toBeNull();
})->with(['no cadastro' => false, 'só no saldo do paciente' => true]);

it('procedimento de pacote já todo usado também não é excluído', function () {
    $this->actingAs($this->user);
    $saldo = pacoteVendido($this->user, 1);
    Pacote::sole()->itens()->delete();
    PacoteFluxo::darBaixa($saldo, Fuso::hoje(), $this->user);

    Livewire::test(EditProcedimento::class, ['record' => $saldo->procedimento_id])->callAction('delete')->assertNotified('Este procedimento está em um pacote');
});

it('ao editar, o procedimento de uma linha gravada não muda; trocar é remover e adicionar', function () {
    $this->actingAs($this->user);
    [$a, $b] = [($this->proc)('A'), ($this->proc)('B')];
    $pacote = Pacote::create(['nome' => 'Combo', 'preco' => '100.00']);
    $i1 = $pacote->itens()->create(['procedimento_id' => $a, 'sessoes' => 1]);
    $i2 = $pacote->itens()->create(['procedimento_id' => $b, 'sessoes' => 2]);

    Livewire::test(EditPacote::class, ['record' => $pacote->id])
        ->set("data.itens.record-{$i1->id}.procedimento_id", $b)->set("data.itens.record-{$i2->id}.procedimento_id", $a)
        ->call('save')->assertHasNoFormErrors();
    expect($pacote->itens()->pluck('sessoes', 'procedimento_id')->all())->toBe([$a => 1, $b => 2]);

    $tela = Livewire::test(EditPacote::class, ['record' => $pacote->id]);
    $itens = $tela->get('data.itens');
    unset($itens["record-{$i1->id}"]);
    $tela->set('data.itens', $itens + ['novo' => ['procedimento_id' => $a, 'sessoes' => 5]])->call('save')->assertHasNoFormErrors();
    expect($pacote->itens()->where('procedimento_id', $a)->sole()->sessoes)->toBe(5);
});
