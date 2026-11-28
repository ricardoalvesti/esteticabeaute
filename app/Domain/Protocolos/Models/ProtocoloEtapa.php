<?php

namespace App\Domain\Protocolos\Models;

use App\Domain\Procedimentos\Models\Procedimento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sem `conta_id` próprio: sempre alcançada pelo protocolo, que é filtrado pela clínica. */
class ProtocoloEtapa extends Model
{
    protected $table = 'protocolo_etapas';

    protected $guarded = ['id'];

    public function protocolo(): BelongsTo
    {
        return $this->belongsTo(Protocolo::class);
    }

    public function procedimento(): BelongsTo
    {
        return $this->belongsTo(Procedimento::class);
    }
}
