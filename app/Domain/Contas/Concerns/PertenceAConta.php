<?php

namespace App\Domain\Contas\Concerns;

use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Exceptions\ContaDiferenteDaAtual;
use App\Domain\Contas\Models\Conta;
use App\Domain\Contas\Scopes\ContaScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dado de uma clínica: consultas filtradas pela clínica ativa e `conta_id` preenchido ao criar.
 * Para ignorar o filtro (backoffice, rotinas) use `withoutGlobalScope(ContaScope::class)` de forma explícita.
 */
trait PertenceAConta
{
    public static function bootPertenceAConta(): void
    {
        static::addGlobalScope(new ContaScope);

        static::creating(function (Model $modelo) {
            $atual = app(ContaAtual::class)->exigir();

            if ($modelo->conta_id === null) {
                $modelo->conta_id = $atual;
            } elseif ((int) $modelo->conta_id !== $atual) {
                throw new ContaDiferenteDaAtual((int) $modelo->conta_id, $atual);
            }
        });
    }

    public function conta(): BelongsTo
    {
        return $this->belongsTo(Conta::class);
    }
}
