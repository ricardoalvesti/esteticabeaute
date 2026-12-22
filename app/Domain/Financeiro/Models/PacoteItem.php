<?php

namespace App\Domain\Financeiro\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Procedimentos\Models\Procedimento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PacoteItem extends Model
{
    use PertenceAConta;

    protected $table = 'pacote_itens';

    protected $guarded = ['id', 'conta_id'];

    protected function casts(): array
    {
        return ['sessoes' => 'integer'];
    }

    public function pacote(): BelongsTo
    {
        return $this->belongsTo(Pacote::class);
    }

    public function procedimento(): BelongsTo
    {
        return $this->belongsTo(Procedimento::class);
    }
}
