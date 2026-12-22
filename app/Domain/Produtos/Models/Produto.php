<?php

namespace App\Domain\Produtos\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Produto aplicado nos procedimentos. Não se exclui, só se desativa; as fichas guardam o nome como texto. */
class Produto extends Model
{
    use PertenceAConta;

    public const UNIDADES = ['U' => 'U (unidades)', 'mL' => 'mL'];

    /** No cadastro existe também o item de prateleira, que se vende mas não se aplica. */
    public const UNIDADES_CADASTRO = self::UNIDADES + ['un' => 'un (item de venda)'];

    protected $table = 'produtos';

    protected $guarded = ['id', 'conta_id'];

    protected $attributes = ['ativo' => true];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    public function marca(): BelongsTo
    {
        return $this->belongsTo(Marca::class);
    }

    public function rotulo(): string
    {
        return $this->marca ? $this->descricao.' · '.$this->marca->nome : $this->descricao;
    }

    /** @return list<string> nomes dos produtos ativos que se aplicam (sem os itens de venda), para sugerir nos campos de produto */
    public static function sugestoes(?string $unidade = null): array
    {
        return static::query()->with('marca')->where('ativo', true)
            ->whereIn('unidade', array_keys(self::UNIDADES))
            ->when($unidade, fn ($query) => $query->where('unidade', $unidade))
            ->orderBy('descricao')->get()->map(fn (self $p) => $p->rotulo())->values()->all();
    }
}
