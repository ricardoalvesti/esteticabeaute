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

    /** A nota de produto ainda só tem o emissor de teste. */
    public const CANAIS = ['simulado' => 'Simulado (sem valor fiscal)'];

    public const CANAIS_NFSE = ['simulado' => 'Simulado (sem valor fiscal)', 'nacional' => 'Emissor Nacional (governo)'];

    public const APURACOES_SN = [
        '1' => 'Tributos federais e ISS pelo Simples',
        '2' => 'Federais pelo Simples e ISS pelo município',
        '3' => 'Federais e ISS fora do Simples',
    ];

    protected $table = 'configuracoes_fiscais';

    protected $guarded = ['id', 'conta_id'];

    protected $attributes = [
        'ambiente' => 'homologacao', 'canal_nfse' => 'simulado', 'canal_nfce' => 'simulado',
        'descricao_servico' => 'Serviços de estética', 'serie_nfse' => 1,
    ];

    public static function atual(): self
    {
        return static::query()->first() ?? new self;
    }

    /** Situação no Simples como a DPS pede: 1 não optante, 2 MEI, 3 ME/EPP. */
    public function opSimpNac(): int
    {
        return match ($this->regime) {
            'mei' => 2,
            'simples', 'simples_excesso' => 3,
            default => 1,
        };
    }

    public function regApTribSN(): ?int
    {
        if ($this->opSimpNac() !== 3) {
            return null;
        }

        return (int) ($this->apuracao_sn ?: ($this->regime === 'simples_excesso' ? 2 : 1));
    }
}
