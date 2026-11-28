<?php

namespace App\Domain\Suplementacao\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Item da indicação. Sem `conta_id` próprio: sempre alcançado pela indicação, que é filtrada pela clínica. */
class IndicacaoItem extends Model
{
    protected $table = 'indicacao_itens';

    protected $guarded = ['id'];

    public function suplemento(): BelongsTo
    {
        return $this->belongsTo(Suplemento::class);
    }
}
