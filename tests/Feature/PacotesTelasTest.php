<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Contas\ContaAtual;
use App\Domain\Financeiro\Models\PacientePacote;
use App\Domain\Financeiro\PacoteFluxo;
use App\Domain\Financeiro\SituacaoPacote;
use App\Domain\Financeiro\TipoItem;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Protocolos\Models\Acompanhamento;
use App\Domain\Protocolos\Models\Protocolo;
use App\Filament\Clinica\Pages\Agenda;
use App\Filament\Clinica\Resources\Atendimentos\Pages\CreateAtendimento;
use App\Filament\Clinica\Resources\Atendimentos\Pages\EditAtendimento;
use App\Filament\Clinica\Resources\Atendimentos\Pages\ListAtendimentos;
use App\Filament\Clinica\Resources\Financeiro\Pages\CreateVenda;
use App\Filament\Clinica\Resources\Pacientes\Pages\ViewPaciente;
use App\Filament\Clinica\Resources\Pacientes\RelationManagers\PacotesRelationManager;
use App\Filament\Clinica\Resources\Protocolos\Pages\ViewAcompanhamento;
use App\Filament\Clinica\Resources\Protocolos\RelationManagers\SessoesRelationManager;
use App\Filament\Clinica\Widgets\AgendaDeHoje;
use App\Support\Fuso;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

require_once __DIR__.'/../FinanceiroSupport.php';

beforeEach(function () {
    $this->travelTo(now()->setTime(15, 0));
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    $this->recepcao = criarUsuario($this->conta, PapelUsuario::Recepcao);
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->actingAs($this->user);
    $this->agendar = fn (PacientePacote $p, string $status = 'agendado') => Atendimento::create([
        'paciente_id' => $p->paciente_id, 'procedimento_id' => $p->procedimento_id, 'data_hora' => Fuso::agora(), 'status' => $status,
    ]);
    $this->aba = fn (PacientePacote $p) => Livewire::test(PacotesRelationManager::class, ['ownerRecord' => $p->paciente, 'pageClass' => ViewPaciente::class]);
});

it('o aviso conta a sessão e não oferece Cobrar', function (PapelUsuario $papel, string $tela) {
    $a = ($this->agendar)(pacoteVendido($this->user));
    $a->procedimento->update(['intervalo_manutencao_meses' => 1]);
    $this->actingAs(criarUsuario($this->conta, $papel));

    $tela === 'lista'
        ? Livewire::test(ListAtendimentos::class)->callTableAction('realizado', $a)
        : Livewire::test($tela)->call('marcar', $a->id, 'realizado');

    $aviso = ultimoAviso();
    expect($aviso['body'])->toContain('Restam 9.')->and($aviso['actions'] ?? [])->toBe([]);
    $tela === AgendaDeHoje::class || expect($aviso['body'])->toContain('Retorno previsto');
})->with([[PapelUsuario::Recepcao], [PapelUsuario::Profissional]])->with(['lista', Agenda::class, AgendaDeHoje::class]);

it('a sessão de protocolo dá o mesmo aviso', function (bool $comPacote) {
    $p = pacoteVendido($this->user);
    $protocolo = Protocolo::create(['nome' => 'Teste']);
    $protocolo->etapas()->create(['titulo' => 'Sessão', 'procedimento_id' => $p->procedimento_id, 'dias_apos_inicio' => 0, 'ordem' => 1]);
    $acomp = Acompanhamento::iniciar($comPacote ? $p->paciente : Paciente::create(['nome' => 'Sem pacote']), $protocolo, Fuso::agora());

    Livewire::test(SessoesRelationManager::class, ['ownerRecord' => $acomp, 'pageClass' => ViewAcompanhamento::class])
        ->callTableAction('realizado', $acomp->atendimentos()->first());

    $aviso = ultimoAviso();
    $comPacote ? expect($aviso['body'])->toContain('Restam 9.') : expect(array_column($aviso['actions'], 'name'))->toBe(['cobrar']);
})->with([true, false]);

it('na lista e no Início mostra Pacote no lugar de Cobrar', function () {
    $a = ($this->agendar)(pacoteVendido($this->user), 'realizado');

    Livewire::test(ListAtendimentos::class)->assertTableActionHidden('cobrar', $a)->assertTableActionVisible('pacote', $a);
    Livewire::test(AgendaDeHoje::class)->assertSee('>Pacote<', false)->assertDontSee('>Cobrar<', false);

    PacoteFluxo::desfazer($a->sessao, $this->user, 'Cobrar à parte');
    Livewire::test(ListAtendimentos::class)->assertTableActionVisible('cobrar', $a)->assertTableActionHidden('pacote', $a);
    Livewire::test(AgendaDeHoje::class)->assertDontSee('>Pacote<', false)->assertSee('>Cobrar<', false);
});

it('o Início não faz uma consulta por atendimento de pacote', function () {
    $p = pacoteVendido($this->user, 20);
    $contar = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(AgendaDeHoje::class);

        return count(DB::getQueryLog());
    };
    array_map(fn () => ($this->agendar)($p, 'realizado'), range(1, 2));
    $contar();
    $com2 = $contar();
    array_map(fn () => ($this->agendar)($p, 'realizado'), range(1, 8));

    expect($contar())->toBe($com2);
});

it('vende um pacote pela tela', function () {
    $pacote = cadastrarPacote();
    $tela = Livewire::test(CreateVenda::class)->fillForm(['paciente_id' => Paciente::create(['nome' => 'Ana'])->id, 'forma_pagamento_id' => forma()->id]);
    $linha = 'data.itens.'.array_key_first($tela->get('data.itens'));
    $tela->set("$linha.tipo", 'pacote')->set("$linha.cadastro_id", $pacote->id)->assertSet("$linha.preco", '1.500,00')
        ->call('create')->assertHasNoFormErrors();

    expect(PacientePacote::sole()->restantes())->toBe(10);
});

it('ao abrir a venda de um atendimento que usou pacote, começa por um produto', function () {
    $a = ($this->agendar)(pacoteVendido($this->user), 'realizado');

    expect(Livewire::withQueryParams(['atendimento' => $a->id])->test(CreateVenda::class)->instance()->itemInicial())
        ->toMatchArray(['tipo' => TipoItem::Produto->value, 'cadastro_id' => null, 'preco' => null]);
});

it('a recepção dá baixa e desfaz pela aba do paciente', function () {
    $p = pacoteVendido($this->user);
    $this->actingAs($this->recepcao);

    ($this->aba)($p)->callTableAction('baixa', $p, ['quantidade' => 3])->assertHasNoTableActionErrors();
    expect($p->restantes())->toBe(7);
    ($this->aba)($p)->callTableAction('baixa', $p, ['quantidade' => 8])->assertHasTableActionErrors(['quantidade']);
    ($this->aba)($p)->callTableAction('baixa', $p, ['dia' => Fuso::hoje()->addDay()->toDateString()])->assertHasTableActionErrors(['dia']);

    ($this->aba)($p)->callTableAction('desfazer', $p, ['motivo' => ''])->assertHasTableActionErrors(['motivo']);
    ($this->aba)($p)->callTableAction('desfazer', $p, ['motivo' => 'Engano'])->assertHasNoTableActionErrors();
    expect($p->restantes())->toBe(8)->and($p->usos()->whereNotNull('estornada_em')->sole()->motivo_estorno)->toBe('Engano');
    ($this->aba)($p)->mountTableAction('usos', $p)->assertMountedActionModalSee('Engano');
});

it('só o administrador prorroga e encerra', function () {
    $p = pacoteVendido($this->user, pacote: ['validade_meses' => 1]);
    $this->actingAs($this->recepcao);
    $novo = Fuso::hoje()->addYear()->toDateString();
    ($this->aba)($p)->assertTableActionHidden('prorrogar', $p)->assertTableActionHidden('encerrar', $p)
        ->call('mountTableAction', 'encerrar', (string) $p->id)->call('callMountedTableAction', ['motivo' => 'x']);
    expect($p->fresh()->encerrado_em)->toBeNull();

    $this->actingAs(criarUsuario($this->conta, PapelUsuario::Profissional));
    expect(PacotesRelationManager::canViewForRecord($p->paciente, ViewPaciente::class))->toBeFalse();

    $this->actingAs($this->user);
    $this->travel(3)->months();
    expect($p->fresh()->situacao())->toBe(SituacaoPacote::Vencido);
    ($this->aba)($p)->assertTableActionHidden('baixa', $p)->callTableAction('prorrogar', $p, ['ate' => $novo])->assertHasNoTableActionErrors();
    expect($p->fresh()->situacao())->toBe(SituacaoPacote::Ativo);
});

it('encerrar não mexe nas parcelas, e o próximo atendimento volta a ser cobrado', function () {
    $p = pacoteVendido($this->user, dados: ['condicao' => 'depois', 'vezes' => 3, 'forma_pagamento_id' => null]);
    expect(PacotesRelationManager::getBadge($p->paciente, ViewPaciente::class))->toBe('10');
    ($this->aba)($p)->callTableAction('encerrar', $p, ['motivo' => 'Desistiu'])->assertHasNoTableActionErrors();

    expect($p->fresh()->situacao())->toBe(SituacaoPacote::Encerrado)->and($p->venda->saldo())->toBe(150000)
        ->and(PacotesRelationManager::getBadge($p->paciente, ViewPaciente::class))->toBeNull();

    $a = ($this->agendar)($p);
    Livewire::test(ListAtendimentos::class)->callTableAction('realizado', $a);
    expect(botoesDoAviso())->toBe(['cobrar']);
});

it('o aviso também aparece ao gravar Realizado pelo formulário', function () {
    $p = pacoteVendido($this->user);
    $a = ($this->agendar)($p);
    Livewire::test(EditAtendimento::class, ['record' => $a->id])->fillForm(['status' => 'realizado'])->call('save')->assertHasNoFormErrors();
    expect(ultimoAviso()['body'])->toContain('Restam 9.');

    Livewire::test(CreateAtendimento::class)->fillForm(['paciente_id' => $p->paciente_id, 'procedimento_id' => $p->procedimento_id,
        'data_hora' => Fuso::agora()->format('Y-m-d H:i:s'), 'status' => 'realizado'])->call('create')->assertHasNoFormErrors();
    expect(ultimoAviso()['body'])->toContain('Restam 8.');

    Livewire::test(EditAtendimento::class, ['record' => $a->id])->fillForm(['observacoes' => 'Pele sensível'])->call('save')->assertHasNoFormErrors();
    expect(ultimoAviso()['body'])->toBeNull();
});

it('paciente excluído: mostra Pacote sem link para uma ficha que não abre', function () {
    $a = ($this->agendar)(pacoteVendido($this->user), 'realizado');
    $a->paciente->delete();

    Livewire::test(AgendaDeHoje::class)->assertSee('>Pacote<', false)->assertDontSee('relation=pacotes', false);
    Livewire::test(ListAtendimentos::class)->assertTableActionVisible('pacote', $a)->assertDontSee('relation=pacotes', false);
});

it('o uso de um atendimento excluído não aparece como baixa à mão', function () {
    $p = pacoteVendido($this->user);
    ($this->agendar)($p, 'realizado')->delete();

    ($this->aba)($p)->mountTableAction('usos', $p)->assertMountedActionModalSee('De um atendimento excluído')->assertMountedActionModalDontSee('Baixa dada à mão');
});
