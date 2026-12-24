<?php

namespace App\Domain\Relatorios;

use App\Support\Dinheiro;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** O resultado de um relatório. Tela, CSV, Excel e PDF leem daqui, por isso sempre mostram o mesmo. */
final readonly class Dados
{
    /**
     * @param  list<Coluna>  $colunas
     * @param  Collection<int, array<string, mixed>>  $linhas
     * @param  list<array{string, string}>  $resumo  rótulo e valor já formatado
     */
    public function __construct(
        public array $colunas,
        public Collection $linhas,
        public array $resumo,
        public ?string $nota = null,
    ) {}

    /** @return list<Coluna> sem o que só faz sentido na tela */
    public function colunasDeArquivo(): array
    {
        return array_values(array_filter($this->colunas, fn (Coluna $c) => ! $c->tipo->soNaTela()));
    }

    /** @return array<string, int> */
    public function totais(): array
    {
        $totais = [];

        foreach ($this->colunas as $coluna) {
            if ($coluna->soma) {
                $totais[$coluna->chave] = (int) $this->linhas->sum($coluna->chave);
            }
        }

        return $totais;
    }

    /** "Ana Beatriz Lima" vira "A. B. L." */
    public function comIniciais(): self
    {
        $chaves = collect($this->colunas)->where('tipo', TipoColuna::Paciente)->pluck('chave');

        return new self($this->colunas, $this->linhas->map(function (array $linha) use ($chaves) {
            foreach ($chaves as $chave) {
                $linha[$chave] = collect(preg_split('/\s+/u', trim((string) $linha[$chave]), -1, PREG_SPLIT_NO_EMPTY))
                    ->map(fn (string $parte) => mb_strtoupper(mb_substr($parte, 0, 1)).'.')->join(' ');
            }

            return $linha;
        }), $this->resumo, $this->nota);
    }

    /**
     * As linhas que têm o texto em alguma coluna de texto, sem ligar para acento nem maiúscula.
     *
     * @param  list<Coluna>  $colunas
     */
    public static function buscar(Collection $linhas, array $colunas, string $busca): Collection
    {
        $limpo = fn (?string $texto) => Str::lower(Str::ascii((string) $texto));
        $busca = $limpo(trim($busca));

        if ($busca === '') {
            return $linhas->values();
        }

        $chaves = collect($colunas)->filter(fn (Coluna $c) => $c->tipo->pesquisavel())->pluck('chave');

        return $linhas->filter(fn (array $l) => $chaves->contains(fn (string $c) => str_contains($limpo($l[$c] ?? ''), $busca)))->values();
    }

    /** Acrescenta `barra`, de 0 a 100, em relação à maior linha. */
    public static function comBarra(Collection $linhas, string $chave): Collection
    {
        $maior = max(1, (int) $linhas->max($chave));

        return $linhas->map(fn (array $l) => $l + ['barra' => (int) round($l[$chave] * 100 / $maior)]);
    }

    /** @return array{string, string} */
    public static function emReais(string $rotulo, int $centavos): array
    {
        return [$rotulo, Dinheiro::formatar($centavos)];
    }
}
