<?php

namespace App\Domain\Fiscal\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use Illuminate\Database\Eloquent\Model;

/** Os dados da clínica que emite a nota. Uma por clínica. */
class ConfiguracaoFiscal extends Model
{
    use PertenceAConta;

    public const REGIMES = [
        'simples' => 'Simples Nacional',
        'simples_excesso' => 'Simples Nacional (acima do sublimite)',
        'normal' => 'Regime normal',
        'mei' => 'MEI',
    ];

    public const AMBIENTES = ['homologacao' => 'Homologação (teste)', 'producao' => 'Produção'];

    /** Só o emissor de teste existe por enquanto; os do parceiro e do governo vêm nas próximas versões. */
    public const CANAIS = ['simulado' => 'Simulado (sem valor fiscal)'];

    protected $table = 'configuracoes_fiscais';

    protected $guarded = ['id', 'conta_id'];

    protected $attributes = [
        'ambiente' => 'homologacao', 'canal_nfse' => 'simulado', 'canal_nfce' => 'simulado',
        'descricao_servico' => 'Serviços de estética',
    ];

    public static function atual(): self
    {
        return static::query()->first() ?? new self;
    }
}
