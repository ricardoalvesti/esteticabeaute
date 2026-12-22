<?php

namespace App\Domain\Fiscal\Jobs;

use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Roda no worker, sem usuário: a clínica vem no próprio trabalho. Só leva números, nunca dados. */
abstract class TrabalhoDeNota implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1; // quem repete é a conferência, depois de consultar

    public int $timeout = 60;

    public int $uniqueFor = 300; // um trabalho de cada tipo por nota na fila

    public function __construct(public int $contaId, public int $notaId) {}

    public function uniqueId(): string
    {
        return static::class.':'.$this->notaId;
    }

    public function handle(): void
    {
        app(ContaAtual::class)->comoConta(Conta::findOrFail($this->contaId), fn () => $this->fazer());
    }

    abstract protected function fazer(): void;
}
