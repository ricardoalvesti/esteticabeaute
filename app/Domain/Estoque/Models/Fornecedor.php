<?php

namespace App\Domain\Estoque\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** De quem a clínica compra. Não se exclui, só se desativa. */
class Fornecedor extends Model
{
    use PertenceAConta;

    protected $table = 'fornecedores';

    protected $guarded = ['id', 'conta_id'];

    protected $attributes = ['ativo' => true];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    public function compras(): HasMany
    {
        return $this->hasMany(Compra::class);
    }
}
