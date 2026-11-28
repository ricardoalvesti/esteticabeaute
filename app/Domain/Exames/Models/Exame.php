<?php

namespace App\Domain\Exames\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Exame extends Model
{
    use PertenceAConta;

    protected $table = 'exames';

    protected $guarded = ['id', 'conta_id'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    /** Sugestões de partida (exames laboratoriais comuns). A clínica e o responsável técnico decidem o que usar. */
    public const SUGESTOES = [
        'Hemograma completo' => ['Sangue', 'Jejum não obrigatório, salvo orientação do laboratório.'],
        'Glicemia de jejum' => ['Sangue', 'Jejum de 8 a 12 horas.'],
        'Hemoglobina glicada' => ['Sangue', null],
        'Ferritina' => ['Sangue', null],
        'Ferro sérico' => ['Sangue', 'Jejum de 8 a 12 horas.'],
        'Vitamina D (25-OH)' => ['Vitaminas', null],
        'Vitamina B12' => ['Vitaminas', 'Jejum de 8 horas.'],
        'Ácido fólico' => ['Vitaminas', 'Jejum de 8 horas.'],
        'TSH e T4 livre' => ['Hormônios', null],
        'Colesterol total e frações' => ['Sangue', 'Jejum de 12 horas.'],
        'Triglicerídeos' => ['Sangue', 'Jejum de 12 horas.'],
        'TGO e TGP' => ['Fígado', null],
        'Creatinina e ureia' => ['Rins', null],
        'Coagulograma' => ['Sangue', 'Informe ao laboratório se usa anticoagulante.'],
        'Beta-HCG' => ['Hormônios', null],
        'Urina tipo 1' => ['Urina', 'Primeira urina da manhã, jato médio.'],
    ];

    /** Cria na clínica ativa os exames sugeridos que ainda não existem. Devolve quantos foram criados. */
    public static function carregarSugestoes(): int
    {
        $criados = 0;

        foreach (self::SUGESTOES as $nome => [$categoria, $preparo]) {
            $exame = static::firstOrCreate(['nome' => $nome], ['categoria' => $categoria, 'preparo' => $preparo, 'ativo' => true]);
            $criados += $exame->wasRecentlyCreated ? 1 : 0;
        }

        return $criados;
    }

    public function solicitacoes(): BelongsToMany
    {
        return $this->belongsToMany(SolicitacaoExame::class, 'exame_solicitacao_exame', 'exame_id', 'solicitacao_exame_id');
    }
}
