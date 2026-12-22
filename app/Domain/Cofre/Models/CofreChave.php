<?php

namespace App\Domain\Cofre\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use Illuminate\Database\Eloquent\Model;

/** O par de chaves da clínica. A privada fica selada pela chave mestra. */
class CofreChave extends Model
{
    use PertenceAConta;

    protected $table = 'cofre_chaves';

    protected $guarded = ['id', 'conta_id'];

    protected $hidden = ['privada_selada'];
}
