<?php

namespace App\Domain\Fichas\Models;

use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Fichas\StatusFicha;
use App\Domain\Fichas\TipoPlano;
use App\Domain\Pacientes\Models\Paciente;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Ficha de anamnese de um paciente, com a cópia do modelo usado. */
class Ficha extends Model
{
    use PertenceAConta;

    protected $table = 'fichas';

    protected $guarded = ['id', 'conta_id'];

    protected $attributes = [
        'status' => 'rascunho',
    ];

    protected function casts(): array
    {
        return [
            'status' => StatusFicha::class,
            'copia_modelo' => 'array',
            'respostas' => 'array',
            'alertas' => 'array',
            'produto_informado' => 'array',
            'aceites' => 'array',
            'assinada_em' => 'datetime',
            'finalizada_em' => 'datetime',
            'revogada_em' => 'datetime',
        ];
    }

    public function rascunho(): bool
    {
        return $this->status === StatusFicha::Rascunho;
    }

    public function nome(): string
    {
        return (string) ($this->copia_modelo['nome'] ?? 'Ficha');
    }

    public function tipoPlano(): TipoPlano
    {
        return TipoPlano::tryFrom((string) ($this->copia_modelo['tipo_plano'] ?? '')) ?? TipoPlano::Nenhum;
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class)->withTrashed();
    }

    public function atendimento(): BelongsTo
    {
        return $this->belongsTo(Atendimento::class);
    }

    public function modelo(): BelongsTo
    {
        return $this->belongsTo(FichaModelo::class, 'ficha_modelo_id');
    }

    public function profissional(): BelongsTo
    {
        return $this->belongsTo(User::class, 'profissional_id');
    }

    public function mapas(): HasMany
    {
        return $this->hasMany(MapaAplicacao::class);
    }
}
