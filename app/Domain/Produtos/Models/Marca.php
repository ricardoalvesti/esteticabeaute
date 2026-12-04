<?php

namespace App\Domain\Produtos\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Marca dos produtos usados pela clínica. */
class Marca extends Model
{
    use PertenceAConta;

    protected $table = 'marcas';

    protected $guarded = ['id', 'conta_id'];

    protected $attributes = ['ativo' => true];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    public function produtos(): HasMany
    {
        return $this->hasMany(Produto::class);
    }
}
