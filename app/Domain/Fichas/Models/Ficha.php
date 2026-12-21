<?php

namespace App\Domain\Fichas\Models;

use App\Domain\Acesso\DocumentoProfissional;
use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Fichas\Exceptions\FichaTravada;
use App\Domain\Fichas\StatusFicha;
use App\Domain\Fichas\TipoPlano;
use App\Domain\Pacientes\Models\Paciente;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Ficha de anamnese de um paciente, com a cópia do modelo usado. */
class Ficha extends Model
{
    use PertenceAConta, SoftDeletes;

    protected $table = 'fichas';

    protected $guarded = ['id', 'conta_id'];

    protected $attributes = [
        'status' => 'rascunho',
    ];

    /** O que o paciente assinou: não muda depois do rascunho. */
    private const TRAVADOS = [
        'paciente_id', 'copia_modelo', 'respostas', 'alertas', 'opcao', 'produto_informado', 'aceites',
        'assinatura_paciente_path', 'assinada_em', 'assinada_conduzida_por', 'assinada_conduzida_nome', 'hash', 'ip', 'aparelho',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $ficha) {
            $antes = $ficha->getOriginal('status');

            if ($antes === StatusFicha::Rascunho) {
                return;
            }

            // Finalizada, revogada e substituída são o fim da linha; assinada nunca volta a rascunho.
            if ($antes !== StatusFicha::Assinada || $ficha->status === StatusFicha::Rascunho || $ficha->isDirty(self::TRAVADOS)) {
                throw new FichaTravada;
            }
        });

        // Excluir só esconde (exclusão lógica); apagar de vez nunca.
        static::deleting(function (self $ficha) {
            if ($ficha->isForceDeleting() || ! in_array($ficha->getOriginal('status'), [StatusFicha::Rascunho, StatusFicha::Revogada], true)) {
                throw new FichaTravada('Só ficha em rascunho ou revogada pode ser excluída.');
            }
        });
    }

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
            'usa_mapa' => 'boolean',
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
        $tipo = $this->tipoPlanoDoModelo();

        // Modelo "Sem plano" que ganhou o mapa passa a registrar na unidade escolhida.
        if ($tipo === TipoPlano::Nenhum && $this->usa_mapa && $this->mapa_unidade !== null) {
            return $this->mapa_unidade === 'mL' ? TipoPlano::Volume : TipoPlano::Unidades;
        }

        return $tipo;
    }

    public function tipoPlanoDoModelo(): TipoPlano
    {
        return TipoPlano::tryFrom((string) ($this->copia_modelo['tipo_plano'] ?? '')) ?? TipoPlano::Nenhum;
    }

    /** Vale o ajuste da ficha; sem ele, o do modelo (fichas antigas sempre tinham mapa). */
    public function usaMapa(): bool
    {
        return $this->tipoPlano() !== TipoPlano::Nenhum && (bool) ($this->usa_mapa ?? $this->copia_modelo['usa_mapa'] ?? true);
    }

    /** Documento de quem finalizou, como estava naquele dia. */
    /** O modelo desta ficha tinha termo de revogação? (Fichas antigas sempre tinham.) */
    public function temRevogacao(): bool
    {
        return filled($this->copia_modelo['termo_revogacao'] ?? null) || $this->revogada_em !== null;
    }

    public function documentoProfissional(): ?string
    {
        return DocumentoProfissional::montar($this->conselho, $this->conselho_numero, $this->profissional_cpf);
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
