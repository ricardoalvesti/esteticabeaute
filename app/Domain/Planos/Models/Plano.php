<?php

namespace App\Domain\Planos\Models;

use App\Domain\Contas\Models\Conta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plano extends Model
{
    protected $table = 'planos';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'preco_mensal' => 'decimal:2',
            'ativo' => 'boolean',
            'modulo_financeiro' => 'boolean',
        ];
    }

    public function contas(): HasMany
    {
        return $this->hasMany(Conta::class);
    }
}
