<?php

namespace App\Domain\Suplementacao\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Suplemento extends Model
{
    use PertenceAConta;

    protected $table = 'suplementos';

    protected $guarded = ['id', 'conta_id'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    public function sintomas(): BelongsToMany
    {
        return $this->belongsToMany(Sintoma::class, 'sintoma_suplemento', 'suplemento_id', 'sintoma_id');
    }
}
