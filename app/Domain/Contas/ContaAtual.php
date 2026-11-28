<?php

namespace App\Domain\Contas;

use App\Domain\Contas\Exceptions\SemContaAtiva;
use App\Domain\Contas\Models\Conta;
use App\Support\Rls;

/**
 * Clínica em uso na requisição ou job. Registrada como `scoped`: o Octane a zera a cada requisição,
 * então uma clínica nunca "vaza" para a requisição seguinte.
 * Cada mudança também é repassada ao banco (RLS), que passa a filtrar por essa clínica.
 */
class ContaAtual
{
    private ?int $id = null;

    public function id(): ?int
    {
        return $this->id;
    }

    public function definir(?Conta $conta): void
    {
        $this->definirId($conta?->id);
    }

    public function definirId(?int $id): void
    {
        $this->id = $id;
        Rls::definirConta($id);
    }

    public function limpar(): void
    {
        $this->definirId(null);
    }

    /** Falha fechada: gravar dados de clínica sem clínica ativa é erro. */
    public function exigir(): int
    {
        return $this->id ?? throw new SemContaAtiva;
    }

    /** Executa `$fn` sob outra clínica e restaura a anterior, mesmo com exceção. */
    public function comoConta(Conta $conta, callable $fn): mixed
    {
        $anterior = $this->id;
        $this->definirId($conta->id);

        try {
            return $fn();
        } finally {
            $this->definirId($anterior);
        }
    }
}
