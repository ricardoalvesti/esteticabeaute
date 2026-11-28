<?php

namespace App\Domain\Procedimentos\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use Illuminate\Database\Eloquent\Model;

class Procedimento extends Model
{
    use PertenceAConta;

    protected $table = 'procedimentos';

    protected $guarded = ['id', 'conta_id'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }
}
