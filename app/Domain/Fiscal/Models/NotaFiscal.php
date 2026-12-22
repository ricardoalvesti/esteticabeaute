<?php

namespace App\Domain\Fiscal\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Fiscal\SituacaoNota;
use App\Domain\Fiscal\TipoNota;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Uma nota de uma venda. Grava-se só por NotaFluxo; não se exclui, só se cancela. */
class NotaFiscal extends Model
{
    use PertenceAConta;

    protected $table = 'notas_fiscais';

    protected $guarded = ['id', 'conta_id'];

    protected function casts(): array
    {
        return [
            'tipo' => TipoNota::class,
            'situacao' => SituacaoNota::class,
            'valor' => 'decimal:2',
            'envio_incerto' => 'boolean',
            'emitente' => 'array',
            'tomador' => 'array',
            'itens' => 'array',
            'emitida_em' => 'datetime',
            'enviada_em' => 'datetime',
            'cancelamento_pedido_em' => 'datetime',
            'cancelada_em' => 'datetime',
        ];
    }

    public function venda(): BelongsTo
    {
        return $this->belongsTo(Venda::class);
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(NotaEvento::class, 'nota_id')->orderBy('id');
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'criada_por');
    }
}
