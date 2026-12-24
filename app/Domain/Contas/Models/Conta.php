<?php

namespace App\Domain\Contas\Models;

use App\Domain\Contas\StatusConta;
use App\Domain\Fichas\ModelosPadrao;
use App\Domain\Financeiro\CategoriasPadrao;
use App\Domain\Financeiro\FormasPadrao;
use App\Domain\Planos\Models\Plano;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Uma clínica cliente do sistema (cliente do backoffice). */
class Conta extends Model
{
    protected $table = 'contas';

    protected $guarded = ['id'];

    protected $attributes = [
        'status' => 'teste',
    ];

    protected function casts(): array
    {
        return [
            'status' => StatusConta::class,
            'controla_estoque' => 'boolean',
            'usa_logo_propria' => 'boolean',
            'comissao_no_recebimento' => 'boolean',
            'comissao_desconta_taxa' => 'boolean',
            'comissao_desconta_custo' => 'boolean',
            'teste_ate' => 'date',
            'contratada_em' => 'datetime',
            'suspensa_em' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Toda clínica nova já começa com os modelos de ficha, as formas de pagamento e as categorias de despesa.
        static::created(function (self $conta) {
            ModelosPadrao::criarPara($conta);
            FormasPadrao::criarPara($conta);
            CategoriasPadrao::criarPara($conta);
        });
    }

    public function plano(): BelongsTo
    {
        return $this->belongsTo(Plano::class);
    }

    public function usuarios(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function permiteAcesso(): bool
    {
        return $this->status->permiteAcesso();
    }

    public function scopeAtivas(Builder $query): Builder
    {
        return $query->where('status', StatusConta::Ativa->value);
    }

    public function suspender(): void
    {
        $this->update(['status' => StatusConta::Suspensa, 'suspensa_em' => now()]);
    }

    public function reativar(): void
    {
        $this->update(['status' => StatusConta::Ativa, 'suspensa_em' => null, 'contratada_em' => $this->contratada_em ?? now()]);
    }
}
