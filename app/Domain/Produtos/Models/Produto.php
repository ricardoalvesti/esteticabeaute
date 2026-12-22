<?php

namespace App\Domain\Produtos\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Estoque\Models\EstoqueLote;
use App\Domain\Estoque\Models\EstoqueMovimento;
use App\Support\Dinheiro;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
        return ['ativo' => 'boolean', 'conteudo' => 'decimal:2', 'estoque_minimo' => 'decimal:2', 'controla_estoque_desde' => 'datetime'];
    }

    public function marca(): BelongsTo
    {
        return $this->belongsTo(Marca::class);
    }

    /** Produto que se aplica e cujo cadastro ainda não diz quanto vem no frasco: não dá para calcular o custo do que foi usado. */
    public function faltaConteudo(): bool
    {
        return $this->unidade !== 'un' && Dinheiro::doBanco($this->conteudo) <= 0;
    }

    /** Quanto vem em cada embalagem, em centésimos da unidade (frasco de 100 U = 10000). Item de venda ou sem informar: 1. */
    public function conteudoCentesimos(): int
    {
        $conteudo = $this->unidade === 'un' ? 0 : Dinheiro::doBanco($this->conteudo);

        return $conteudo > 0 ? $conteudo : 100;
    }

    /** "160 U" ou "2,5 mL", a partir de centésimos. */
    public function quantidade(int $centesimos): string
    {
        $texto = Dinheiro::paraCampo($centesimos);

        return (str_ends_with($texto, ',00') ? substr($texto, 0, -3) : rtrim($texto, '0')).' '.$this->unidade;
    }

    public function movimentosDeEstoque(): HasMany
    {
        return $this->hasMany(EstoqueMovimento::class);
    }

    public function lotes(): HasMany
    {
        return $this->hasMany(EstoqueLote::class);
    }

    private const SALDO_SQL = '(select coalesce(sum(m.quantidade), 0) from estoque_movimentos m where m.produto_id = produtos.id and m.estornado_em is null)';

    /** Só os controlados, já com `saldo_soma`, `proxima_validade` e `valor_em_estoque`. */
    public function scopeComEstoque(Builder $query): Builder
    {
        $lotes = 'from estoque_lotes l join (select estoque_lote_id, sum(quantidade) as saldo from estoque_movimentos where estornado_em is null group by estoque_lote_id) s on s.estoque_lote_id = l.id where l.produto_id = produtos.id and s.saldo > 0';

        return $query->whereNotNull('controla_estoque_desde')->select('produtos.*')
            ->selectRaw(self::SALDO_SQL.' as saldo_soma')
            ->selectRaw("(select min(l.validade) {$lotes}) as proxima_validade")
            ->selectRaw("(select sum(round(l.custo_total * s.saldo / l.quantidade, 2)) {$lotes}) as valor_em_estoque");
    }

    /** No mínimo ou abaixo dele; sem mínimo, só o saldo negativo. Igual a `estoqueBaixo()`. */
    public function scopeComEstoqueBaixo(Builder $query): Builder
    {
        return $query->whereNotNull('controla_estoque_desde')->whereRaw('('.self::SALDO_SQL.' < 0 or '.self::SALDO_SQL.' <= estoque_minimo)');
    }

    public function estoqueBaixo(): bool
    {
        $saldo = Dinheiro::doBanco($this->saldo_soma);

        return $saldo < 0 || ($this->estoque_minimo !== null && $saldo <= Dinheiro::doBanco($this->estoque_minimo));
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
