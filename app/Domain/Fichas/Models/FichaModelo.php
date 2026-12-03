<?php

namespace App\Domain\Fichas\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Fichas\TipoPlano;
use App\Domain\Procedimentos\Models\Procedimento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Modelo de ficha: perguntas, plano de tratamento e textos que a clínica pode ajustar. */
class FichaModelo extends Model
{
    use PertenceAConta;

    /** Campos que formam o conteúdo da ficha: são copiados para cada ficha criada. */
    public const CONTEUDO = [
        'nome', 'tipo_plano', 'conjunto_regioes', 'sessoes_padrao', 'perguntas', 'opcoes', 'produtos',
        'termo_paciente', 'termo_produto', 'termo_imagem', 'termo_profissional', 'termo_revogacao',
    ];

    protected $table = 'ficha_modelos';

    protected $guarded = ['id', 'conta_id'];

    protected $attributes = [
        'conjunto_regioes' => 'padrao',
        'sessoes_padrao' => 3,
        'versao' => 1,
        'ativo' => true,
    ];

    protected function casts(): array
    {
        return [
            'tipo_plano' => TipoPlano::class,
            'perguntas' => 'array',
            'opcoes' => 'array',
            'produtos' => 'array',
            'sessoes_padrao' => 'integer',
            'versao' => 'integer',
            'ativo' => 'boolean',
        ];
    }

    /** Retrato do modelo, guardado na ficha para que mudanças futuras não a alterem. */
    public function copia(): array
    {
        $copia = [];

        foreach (self::CONTEUDO as $campo) {
            $copia[$campo] = $campo === 'tipo_plano' ? $this->tipo_plano->value : $this->{$campo};
        }

        return $copia + ['versao' => $this->versao];
    }

    public function procedimentos(): HasMany
    {
        return $this->hasMany(Procedimento::class);
    }

    public function fichas(): HasMany
    {
        return $this->hasMany(Ficha::class);
    }
}
