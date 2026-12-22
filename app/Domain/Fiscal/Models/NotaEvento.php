<?php

namespace App\Domain\Fiscal\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use Illuminate\Database\Eloquent\Model;

/** O histórico da nota: o que aconteceu, quando e por quem. Sem dados do paciente. */
class NotaEvento extends Model
{
    use PertenceAConta;

    protected $table = 'nota_eventos';

    protected $guarded = ['id', 'conta_id'];
}
