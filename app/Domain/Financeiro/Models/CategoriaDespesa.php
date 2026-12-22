<?php

namespace App\Domain\Financeiro\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use Illuminate\Database\Eloquent\Model;

/** Onde a despesa se encaixa no resultado. Não se exclui, só se desativa. */
class CategoriaDespesa extends Model
{
    use PertenceAConta;

    protected $table = 'categorias_despesa';

    protected $guarded = ['id', 'conta_id'];

    protected $attributes = ['ativo' => true, 'ordem' => 99];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }
}
