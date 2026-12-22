<?php

namespace App\Domain\Financeiro\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Uma linha de fechamento: o que foi pago (ou descontado) por um item vendido ou uma sessão. */
class Comissao extends Model
{
    use PertenceAConta;

    protected $table = 'comissoes';

    protected $guarded = ['id', 'conta_id'];

    protected function casts(): array
    {
        return ['valor' => 'decimal:2', 'data' => 'date'];
    }

    public function fechamento(): BelongsTo
    {
        return $this->belongsTo(FechamentoComissao::class, 'fechamento_id');
    }
}
