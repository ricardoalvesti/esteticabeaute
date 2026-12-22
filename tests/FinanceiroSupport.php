<?php

use App\Domain\Financeiro\Models\FormaPagamento;
use App\Domain\Financeiro\Models\PacientePacote;
use App\Domain\Financeiro\Models\Pacote;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Financeiro\VendaFluxo;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Models\User;
use Illuminate\Support\Str;

require_once __DIR__.'/Support.php';

function forma(string $nome = 'Pix'): FormaPagamento
{
    return FormaPagamento::where('nome', $nome)->firstOrFail();
}

/** Venda de um procedimento novo (sob a clínica ativa). `$dados` troca qualquer campo do registro. */
function vender(User $autor, int $preco = 18000, array $dados = []): Venda
{
    $procedimento = Procedimento::create(['nome' => 'Procedimento '.Str::random(8), 'preco' => '180.00', 'custo' => '40.00']);

    return VendaFluxo::registrar($dados + [
        'chave' => (string) Str::uuid(),
        'paciente_id' => $dados['paciente_id'] ?? Paciente::create(['nome' => 'Marina Fictícia', 'telefone' => '(85) 98811-2233'])->id,
        'itens' => [['tipo' => 'procedimento', 'id' => $procedimento->id, 'quantidade' => 1, 'preco' => $preco]],
        'condicao' => 'agora',
        'forma_pagamento_id' => forma()->id,
    ], $autor);
}

/** Cadastra um pacote com um procedimento novo de R$ 180,00 (custo R$ 40,00). */
function cadastrarPacote(int $sessoes = 10, array $dados = []): Pacote
{
    $procedimento = Procedimento::create(['nome' => 'Limpeza '.Str::random(8), 'preco' => '180.00', 'custo' => '40.00']);
    $pacote = Pacote::create($dados + ['nome' => 'Pacote '.Str::random(8), 'preco' => '1500.00']);
    $pacote->itens()->create(['procedimento_id' => $procedimento->id, 'sessoes' => $sessoes]);

    return $pacote;
}

/** Vende um pacote e devolve o saldo do paciente. `$dados` troca qualquer campo da venda. */
function pacoteVendido(User $autor, int $sessoes = 10, array $dados = [], array $pacote = []): PacientePacote
{
    $cadastro = cadastrarPacote($sessoes, $pacote);
    $venda = vender($autor, 0, $dados + ['itens' => [['tipo' => 'pacote', 'id' => $cadastro->id, 'quantidade' => 1, 'preco' => 150000]]]);

    return PacientePacote::where('venda_id', $venda->id)->sole();
}

/** O último aviso mostrado na tela. @return array<string, mixed> */
function ultimoAviso(): array
{
    app(\Filament\Notifications\NotificationMailbox::class)->flush();
    $caixa = new \Filament\Notifications\Livewire\Notifications;
    $caixa->mount();
    $caixa->pullNotifications();
    $ultimo = collect($caixa->notifications->toArray())->last();
    expect($ultimo)->not->toBeNull();

    return $ultimo;
}

/** Nomes dos botões do último aviso. */
function botoesDoAviso(): array
{
    return array_column(ultimoAviso()['actions'] ?? [], 'name');
}
