<?php

namespace App\Domain\Financeiro\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** O que se acertou pagar a um profissional. Grava-se só por ComissaoFluxo; não se exclui, se cancela. */
class FechamentoComissao extends Model
{
    use PertenceAConta;

    protected $table = 'fechamentos_comissao';

    protected $guarded = ['id', 'conta_id'];

    protected function casts(): array
    {
        return ['ate' => 'date', 'total' => 'decimal:2', 'cancelado_em' => 'datetime'];
    }

    public function profissional(): BelongsTo
    {
        return $this->belongsTo(User::class, 'profissional_id');
    }

    public function comissoes(): HasMany
    {
        return $this->hasMany(Comissao::class, 'fechamento_id')->orderBy('data')->orderBy('id');
    }

    public function despesa(): HasOne
    {
        return $this->hasOne(Despesa::class, 'fechamento_id');
    }
}
