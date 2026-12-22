<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Contas\ContaAtual;
use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Domain\Financeiro\Models\Parcela;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Financeiro\SituacaoParcela;
use App\Domain\Financeiro\VendaFluxo;
use App\Filament\Clinica\Resources\Financeiro\Pages\ListParcelas;
use App\Filament\Clinica\Resources\Pacientes\Pages\ViewPaciente;
use App\Filament\Clinica\Resources\Pacientes\RelationManagers\VendasRelationManager;
use App\Support\Fuso;
use Filament\Facades\Filament;
use Illuminate\Support\Str;
use Livewire\Livewire;

require_once __DIR__.'/../FinanceiroSupport.php';

beforeEach(function () {
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->venda = vender($this->user, 10000, ['condicao' => 'depois', 'data' => Fuso::hoje()->subDays(40), 'primeiro_vencimento' => Fuso::hoje()->subDays(5)]);
    $this->parcela = $this->venda->parcelas[0];
    $this->receber = fn (int $c) => VendaFluxo::receber($this->parcela, $c, forma(), Fuso::hoje(), $this->user, (string) Str::uuid());
});

it('dispensa só o que falta, sem contar como recebido', function () {
    ($this->receber)(4000);
    VendaFluxo::dispensar($this->parcela, $this->user, 'Desistiu do tratamento');
    $p = $this->parcela->fresh();

    expect($p->saldo())->toBe(0)->and($p->situacao())->toBe(SituacaoParcela::Dispensada)
        ->and($p->valor_recebido)->toBe('40.00')->and($p->valor_dispensado)->toBe('60.00')
        ->and($p->dispensada_por)->toBe($this->user->id)
        ->and(Parcela::emAberto()->count())->toBe(0)->and(Parcela::atrasadas()->count())->toBe(0)->and(Venda::emAberto()->count())->toBe(0)
        ->and($this->venda->fresh()->situacao()[0])->toBe('Encerrada com dispensa')
        ->and(VendasRelationManager::getBadge($this->venda->paciente, ViewPaciente::class))->toBeNull();
});

it('recusa sem saldo ou com a venda cancelada', function () {
    VendaFluxo::dispensar($this->parcela, $this->user, 'x');
    expect(fn () => VendaFluxo::dispensar($this->parcela, $this->user, 'x'))->toThrow(VendaInvalida::class, 'Esta parcela não tem saldo.')
        ->and(fn () => ($this->receber)(1))->toThrow(VendaInvalida::class, 'O valor é maior que o saldo da parcela.');

    VendaFluxo::cancelar($this->venda, $this->user, 'x');
    expect(fn () => VendaFluxo::dispensar($this->parcela, $this->user, 'x'))->toThrow(VendaInvalida::class, 'Esta venda foi cancelada.');
});

it('estornar depois reabre só o que tinha sido recebido', function () {
    $r = ($this->receber)(4000);
    VendaFluxo::dispensar($this->parcela, $this->user, 'x');
    VendaFluxo::estornar($r, $this->user, 'x');

    expect($this->parcela->fresh()->saldo())->toBe(4000)->and($this->parcela->fresh()->situacao())->toBe(SituacaoParcela::Atrasada);
});

it('só o administrador dispensa, com motivo', function () {
    $this->actingAs(criarUsuario($this->conta, PapelUsuario::Recepcao));
    Livewire::test(ListParcelas::class)->assertTableActionHidden('dispensar', $this->parcela)->call('mountTableAction', 'dispensar', (string) $this->parcela->id)->call('callMountedTableAction', ['motivo' => 'x']);
    expect($this->parcela->fresh()->saldo())->toBe(10000);

    $this->actingAs($this->user);
    Livewire::test(ListParcelas::class)->callTableAction('dispensar', $this->parcela, ['motivo' => ''])->assertHasTableActionErrors(['motivo']);
    Livewire::test(ListParcelas::class)->callTableAction('dispensar', $this->parcela, ['motivo' => 'Desistiu'])->assertHasNoTableActionErrors();
    expect($this->parcela->fresh()->motivo_dispensa)->toBe('Desistiu');
});
