<?php

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Contas\Models\Conta;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Planos\Models\Plano;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Domain\Relatorios\Dados;
use App\Domain\Relatorios\Filtro;
use App\Domain\Relatorios\Relatorio;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

require_once __DIR__.'/ComissaoSupport.php';

/** Atendimento realizado, com paciente e procedimento fictícios novos. */
function atendido(?User $prof, string $quando = '2026-12-10 09:00', array $dados = []): Atendimento
{
    return Atendimento::create($dados + [
        'paciente_id' => $dados['paciente_id'] ?? Paciente::create(['nome' => 'Bia Fictícia'])->id,
        'procedimento_id' => array_key_exists('procedimento_id', $dados) ? $dados['procedimento_id'] : Procedimento::create(['nome' => 'Proc '.Str::random(8), 'preco' => '100.00'])->id,
        'profissional_id' => $prof?->id,
        'data_hora' => Carbon::parse($quando),
        'status' => 'realizado',
    ]);
}

/** Cobra o procedimento do atendimento. `$dados` troca qualquer campo da venda. */
function cobrar(User $autor, Atendimento $a, int $centavos = 10000, array $dados = []): Venda
{
    return vender($autor, 0, $dados + ['paciente_id' => $a->paciente_id, 'atendimento_id' => $a->id,
        'itens' => [['tipo' => 'procedimento', 'id' => $a->procedimento_id, 'quantidade' => 1, 'preco' => $centavos]]]);
}

/** O relatório em dezembro de 2026, ou no período e filtros dados. */
function relatorio(string $chave, User $u, string $de = '2026-12-01', string $ate = '2026-12-31', ?int $profissional = null, string $busca = ''): Dados
{
    return Relatorio::from($chave)->definicao()->dados(new Filtro(Carbon::parse($de), Carbon::parse($ate), $profissional, $busca), $u);
}

/** @return list<string> */
function colunasDe(Dados $d): array
{
    return array_map(fn ($c) => $c->chave, $d->colunas);
}

function semFinanceiro(Conta $conta): void
{
    $conta->update(['plano_id' => Plano::create(['nome' => 'Sem', 'preco_mensal' => 0, 'modulo_financeiro' => false])->id]);
}
