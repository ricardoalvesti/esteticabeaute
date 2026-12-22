<?php

namespace App\Domain\Financeiro\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Exames\Models\Exame;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Domain\Produtos\Models\Produto;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Quanto se paga de comissão. Sem profissional ou sem item, vale para todos. Não se exclui, só se desativa. */
class RegraComissao extends Model
{
    use PertenceAConta;

    protected $table = 'regras_comissao';

    protected $guarded = ['id', 'conta_id'];

    protected $attributes = ['ativo' => true];

    protected function casts(): array
    {
        return ['valor' => 'decimal:2', 'ativo' => 'boolean'];
    }

    public function profissional(): BelongsTo
    {
        return $this->belongsTo(User::class, 'profissional_id');
    }

    public function procedimento(): BelongsTo
    {
        return $this->belongsTo(Procedimento::class);
    }

    public function exame(): BelongsTo
    {
        return $this->belongsTo(Exame::class);
    }

    public function produto(): BelongsTo
    {
        return $this->belongsTo(Produto::class);
    }
}
