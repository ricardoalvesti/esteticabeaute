<?php

namespace App\Domain\Suplementacao\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Sintoma extends Model
{
    use PertenceAConta;

    protected $table = 'sintomas';

    protected $guarded = ['id', 'conta_id'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    /**
     * Sugestões de partida: sintoma => [categoria, suplementos associados]. Servem para a clínica começar rápido;
     * quem decide o que associar e o que indicar é o profissional responsável. Não há doses aqui de propósito.
     */
    public const SUGESTOES = [
        'Cansaço e fadiga' => ['Energia', ['Vitamina B12', 'Ferro', 'Vitamina D']],
        'Queda de cabelo' => ['Cabelo e unhas', ['Biotina', 'Ferro', 'Zinco']],
        'Unhas fracas' => ['Cabelo e unhas', ['Biotina', 'Zinco']],
        'Pele opaca ou ressecada' => ['Pele', ['Vitamina C', 'Vitamina E', 'Ômega 3']],
        'Cicatrização lenta' => ['Pele', ['Vitamina C', 'Zinco']],
        'Dores musculares' => ['Músculos', ['Magnésio', 'Vitamina D']],
        'Dificuldade para dormir' => ['Bem-estar', ['Magnésio']],
        'Imunidade baixa' => ['Imunidade', ['Vitamina C', 'Vitamina D', 'Zinco']],
        'Palidez e olheiras' => ['Pele', ['Ferro', 'Vitamina B12']],
    ];

    /** Cria na clínica ativa os sintomas, suplementos e associações sugeridos. Devolve quantos sintomas novos entraram. */
    public static function carregarSugestoes(): int
    {
        $novos = 0;

        foreach (self::SUGESTOES as $nome => [$categoria, $suplementos]) {
            $sintoma = static::firstOrCreate(['nome' => $nome], ['categoria' => $categoria, 'ativo' => true]);
            $novos += $sintoma->wasRecentlyCreated ? 1 : 0;

            $ids = collect($suplementos)
                ->map(fn ($s) => Suplemento::firstOrCreate(['nome' => $s], ['ativo' => true])->id);

            $sintoma->suplementos()->syncWithoutDetaching($ids->all());
        }

        return $novos;
    }

    public function suplementos(): BelongsToMany
    {
        return $this->belongsToMany(Suplemento::class, 'sintoma_suplemento', 'sintoma_id', 'suplemento_id');
    }
}
