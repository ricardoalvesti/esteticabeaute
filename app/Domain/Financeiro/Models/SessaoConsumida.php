<?php

namespace App\Domain\Financeiro\Models;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Contas\Concerns\PertenceAConta;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Uma sessão usada de um pacote. Não se exclui, só se desfaz. Grava-se só por PacoteFluxo. */
class SessaoConsumida extends Model
{
    use PertenceAConta;

    protected $table = 'sessoes_consumidas';

    protected $guarded = ['id', 'conta_id'];

    protected function casts(): array
    {
        return ['usada_em' => 'date', 'estornada_em' => 'datetime', 'comissao' => 'array'];
    }

    /** "Sessão 3 de 10 do pacote Limpeza 10x. Restam 7." */
    public function frase(): string
    {
        $pacote = $this->pacote;
        $numero = $pacote->usosAtivos()->where('id', '<=', $this->id)->count();
        $restam = $pacote->restantes();

        return "Sessão {$numero} de {$pacote->sessoes} do pacote {$pacote->nome}. ".match ($restam) {
            0 => 'Era a última sessão.',
            1 => 'Resta 1.',
            default => "Restam {$restam}.",
        };
    }

    public function pacote(): BelongsTo
    {
        return $this->belongsTo(PacientePacote::class, 'paciente_pacote_id');
    }

    public function atendimento(): BelongsTo
    {
        return $this->belongsTo(Atendimento::class);
    }

    public function registradaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrada_por');
    }

    public function estornadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'estornada_por');
    }
}
