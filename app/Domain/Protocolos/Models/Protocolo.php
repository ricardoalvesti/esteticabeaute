<?php

namespace App\Domain\Protocolos\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Protocolo extends Model
{
    use PertenceAConta;

    protected $table = 'protocolos';

    protected $guarded = ['id', 'conta_id'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    public function etapas(): HasMany
    {
        return $this->hasMany(ProtocoloEtapa::class)->orderBy('dias_apos_inicio')->orderBy('ordem');
    }

    public function acompanhamentos(): HasMany
    {
        return $this->hasMany(Acompanhamento::class);
    }

    /** Duração em dias: do início até a última etapa. */
    public function duracaoDias(): int
    {
        return (int) $this->etapas->max('dias_apos_inicio');
    }

    public function duracaoTexto(): string
    {
        $d = $this->duracaoDias();

        return match (true) {
            $d === 0 => 'no mesmo dia',
            $d % 30 === 0 => ($d / 30).($d === 30 ? ' mês' : ' meses'),
            $d % 7 === 0 => ($d / 7).($d === 7 ? ' semana' : ' semanas'),
            default => $d.' dias',
        };
    }
}
