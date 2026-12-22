<?php

namespace App\Domain\Financeiro\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use App\Support\Dinheiro;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Pacote de sessões à venda. Não se exclui, só se desativa; o que já foi vendido fica em PacientePacote. */
class Pacote extends Model
{
    use PertenceAConta;

    protected $table = 'pacotes';

    protected $guarded = ['id', 'conta_id'];

    protected $attributes = ['ativo' => true];

    protected function casts(): array
    {
        return ['preco' => 'decimal:2', 'ativo' => 'boolean', 'validade_meses' => 'integer'];
    }

    public function itens(): HasMany
    {
        return $this->hasMany(PacoteItem::class)->orderBy('id');
    }

    /** "10 x Limpeza de pele, 2 x Peeling" */
    public function resumo(): string
    {
        return $this->itens->map(fn (PacoteItem $i) => $i->sessoes.' x '.$i->procedimento->nome)->join(', ');
    }

    /** Custo de todas as sessões; nulo se algum procedimento não tem custo informado. */
    protected function custo(): Attribute
    {
        return Attribute::get(function () {
            $custos = $this->itens->map(fn (PacoteItem $i) => $i->procedimento->custo === null ? null : Dinheiro::doBanco($i->procedimento->custo) * $i->sessoes);

            return $custos->isEmpty() || $custos->contains(null) ? null : Dinheiro::paraBanco((int) $custos->sum());
        });
    }
}
