<?php

namespace App\Domain\Lembretes\Models;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Pacientes\Models\Paciente;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lembrete extends Model
{
    use PertenceAConta;

    public const TIPO_SESSAO = 'sessao';

    public const TIPO_RETORNO = 'retorno';

    public const CANAL_EMAIL = 'email';

    public const CANAL_WHATSAPP = 'whatsapp';

    public const PENDENTE = 'pendente';

    public const ENVIADO = 'enviado';

    public const FALHOU = 'falhou';

    public const IGNORADO = 'ignorado';

    protected $table = 'lembretes';

    protected $guarded = ['id', 'conta_id'];

    protected function casts(): array
    {
        return ['enviado_em' => 'datetime'];
    }

    public function marcarEnviado(): void
    {
        $this->update(['status' => self::ENVIADO, 'enviado_em' => now(), 'erro' => null]);
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class)->withTrashed();
    }

    public function atendimento(): BelongsTo
    {
        return $this->belongsTo(Atendimento::class);
    }

    public function linkWhatsapp(): ?string
    {
        $base = $this->paciente?->linkWhatsapp();

        return $base ? $base.'?text='.rawurlencode($this->mensagem) : null;
    }
}
