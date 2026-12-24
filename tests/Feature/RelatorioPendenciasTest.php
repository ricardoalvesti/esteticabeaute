<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Contas\ContaAtual;
use App\Domain\Financeiro\VendaFluxo;
use App\Domain\Mensagens\Models\MensagemPronta;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Domain\Relatorios\Relatorio;
use App\Support\Fuso;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/../RelatorioSupport.php';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-21 15:00'));
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    $this->actingAs($this->user);
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->ana = profissional($this->conta);
    // Volta a cada mês: o retorno cai um mês depois do atendimento.
    $this->mensal = Procedimento::create(['nome' => 'Peeling', 'preco' => '100.00', 'intervalo_manutencao_meses' => 1]);
    $this->feito = fn (string $quando, array $dados = []) => atendido($this->ana, $quando, $dados + ['procedimento_id' => $this->mensal->id]);
    $this->retornos = fn () => relatorio('retornos', $this->user)->linhas;
});

it('traz os vencidos e os dos próximos 30 dias, do mais antigo para o mais novo', function () {
    ($this->feito)('2026-12-20 09:00'); // 20/01/2027, o último dia
    ($this->feito)('2026-12-21 09:00'); // 21/01/2027, fora
    ($this->feito)('2026-11-20 09:00'); // venceu ontem
    ($this->feito)('2026-11-21 09:00'); // vence hoje

    expect(($this->retornos)()->map(fn ($l) => [$l['previsto']->toDateString(), $l['situacao']])->all())
        ->toBe([['2026-12-20', 'Atrasado'], ['2026-12-21', 'A combinar'], ['2027-01-20', 'A combinar']])
        ->and(relatorio('retornos', $this->user)->resumo)->toBe([['Para combinar', '3'], ['Atrasados', '1']]);
});

it('sai quando já remarcou ou refez o mesmo procedimento', function (string $quando, string $status, bool $mesmo, int $restam) {
    $a = ($this->feito)('2026-11-10 09:00');
    atendido($this->ana, $quando, ['paciente_id' => $a->paciente_id, 'status' => $status]
        + ($mesmo ? ['procedimento_id' => $this->mensal->id] : []));

    expect(($this->retornos)()->where('atendimento_id', $a->id))->toHaveCount($restam);
})->with([
    'agendado hoje' => ['2026-12-21 08:00', 'agendado', true, 0],
    'agendado adiante' => ['2027-01-05 09:00', 'agendado', true, 0],
    'agendamento velho esquecido' => ['2026-12-01 09:00', 'agendado', true, 1],
    'agendado de outro procedimento' => ['2027-01-05 09:00', 'agendado', false, 1],
    'refeito depois' => ['2026-12-05 09:00', 'realizado', true, 0],
    'cancelado' => ['2027-01-05 09:00', 'cancelado', true, 1],
    'faltou' => ['2026-12-10 09:00', 'faltou', true, 1],
]);

it('paciente excluído ou inativo não aparece', function () {
    ($this->feito)('2026-11-10 09:00')->paciente->delete();
    ($this->feito)('2026-11-10 09:00')->paciente->update(['ativo' => false]);

    expect(($this->retornos)())->toBeEmpty();
});

it('o WhatsApp usa a mensagem de retorno, se houver', function () {
    MensagemPronta::query()->delete();
    $com = ['paciente_id' => Paciente::create(['nome' => 'Bia Fictícia', 'telefone' => '(85) 98811-2233'])->id];
    ($this->feito)('2026-11-10 09:00', $com);
    expect(($this->retornos)()->sole()['whatsapp'])->toBe('https://wa.me/5585988112233');

    MensagemPronta::create(['nome' => 'Volte', 'tipo' => 'retorno', 'texto' => 'Oi {paciente}, {clinica}']);
    expect(($this->retornos)()->sole()['whatsapp'])->toBe('https://wa.me/5585988112233?text='.rawurlencode('Oi Bia, Clínica Teste'));

    Paciente::query()->update(['telefone' => null]);
    expect(($this->retornos)()->sole()['whatsapp'])->toBeNull();
});

it('retornos não consultam o banco por linha', function () {
    MensagemPronta::create(['nome' => 'Volte', 'tipo' => 'retorno', 'texto' => 'Oi {paciente}, {clinica}']);
    $contar = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        ($this->retornos)();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $criar = fn () => ($this->feito)('2026-11-10 09:00', ['paciente_id' => Paciente::create(['nome' => 'Bia', 'telefone' => '85988112233'])->id]);
    $criar();
    $contar(); // a clínica do usuário fica carregada
    $antes = $contar();
    foreach (range(1, 5) as $_) {
        $criar();
    }

    expect($contar())->toBe($antes);
});

it('devedores: uma linha por parcela em aberto, só com o que falta', function () {
    $venda = vender($this->user, 30000, ['data' => Carbon::parse('2026-11-01'), 'condicao' => 'depois', 'vezes' => 3, 'primeiro_vencimento' => Carbon::parse('2026-11-21')]);
    [$um, $dois, $tres] = $venda->parcelas->all();
    VendaFluxo::receber($um, 4000, forma(), Fuso::hoje(), $this->user, (string) Str::uuid());
    $d = relatorio('devedores', $this->user);

    expect($d->linhas->map(fn ($l) => [$l['venda'], $l['situacao'], $l['atraso'], $l['falta']])->all())->toBe([
        ["nº {$venda->numero}, parcela 1 de 3", 'Vencida', 30, 6000],
        ["nº {$venda->numero}, parcela 2 de 3", 'A vencer', null, 10000],
        ["nº {$venda->numero}, parcela 3 de 3", 'A vencer', null, 10000],
    ])->and($d->resumo)->toBe([['Total em aberto', 'R$ 260,00'], ['Já vencido', 'R$ 60,00']])
        ->and($d->totais())->toBe(['falta' => 26000])
        ->and($d->linhas[0]['whatsapp'])->toBe('https://wa.me/5585988112233');

    VendaFluxo::dispensar($dois->refresh(), $this->user, 'Acordo');
    expect(relatorio('devedores', $this->user)->linhas)->toHaveCount(2);
});

it('devedores: venda paga ou cancelada não aparece', function () {
    vender($this->user);
    VendaFluxo::cancelar(vender($this->user, dados: ['condicao' => 'depois', 'primeiro_vencimento' => Fuso::hoje()]), $this->user, 'Engano');

    expect(relatorio('devedores', $this->user)->linhas)->toBeEmpty();
});

it('cada papel abre o que pode', function () {
    $pode = fn (string $chave) => array_map(fn ($p) => Relatorio::from($chave)->definicao()->pode(criarUsuario($this->conta, $p)), PapelUsuario::cases());

    expect($pode('retornos'))->toBe([true, true, true])->and($pode('devedores'))->toBe([true, false, true]);
});
