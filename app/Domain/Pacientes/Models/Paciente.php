<?php

namespace App\Domain\Pacientes\Models;

use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Exames\Models\ResultadoExame;
use App\Domain\Fichas\Models\Ficha;
use App\Domain\Protocolos\Models\Acompanhamento;
use App\Domain\Suplementacao\Models\IndicacaoSuplementacao;
use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use App\Domain\Pacientes\FotoPaciente;
use App\Domain\Planos\LimitesDoPlano;
use App\Support\Fuso;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Paciente extends Model
{
    use PertenceAConta, SoftDeletes;

    protected $table = 'pacientes';

    protected $guarded = ['id', 'conta_id'];

    /** O sexo define o rosto usado no mapa de aplicação. */
    public const SEXOS = ['f' => 'Feminino', 'm' => 'Masculino'];

    protected static function booted(): void
    {
        // Limite de pacientes do plano. Roda depois do trait, que já definiu conta_id.
        static::creating(function (self $paciente) {
            $conta = Conta::with('plano')->find($paciente->conta_id ?? app(ContaAtual::class)->id());

            LimitesDoPlano::garantirPaciente($conta);
        });
    }

    protected function casts(): array
    {
        return [
            'data_nascimento' => 'date',
            'aceite_lgpd_em' => 'datetime',
            'foto_autorizada_em' => 'datetime',
            'foto_atualizada_em' => 'datetime',
            'ativo' => 'boolean',
        ];
    }

    public function atendimentos(): HasMany
    {
        return $this->hasMany(Atendimento::class);
    }

    public function resultados(): HasMany
    {
        return $this->hasMany(ResultadoExame::class);
    }

    public function acompanhamentos(): HasMany
    {
        return $this->hasMany(Acompanhamento::class);
    }

    public function mapas(): HasMany
    {
        return $this->hasMany(MapaAplicacao::class);
    }

    public function vendas(): HasMany
    {
        return $this->hasMany(\App\Domain\Financeiro\Models\Venda::class);
    }

    /** Sessões compradas em pacotes. */
    public function pacotes(): HasMany
    {
        return $this->hasMany(\App\Domain\Financeiro\Models\PacientePacote::class);
    }

    public function fichas(): HasMany
    {
        return $this->hasMany(Ficha::class);
    }

    public function indicacoes(): HasMany
    {
        return $this->hasMany(IndicacaoSuplementacao::class);
    }

    /** URL da foto (rota autenticada da equipe), com versão para o navegador não guardar a antiga. Null sem foto. */
    public function fotoUrl(): ?string
    {
        return $this->foto_path
            ? route('pacientes.foto', ['id' => $this->id, 'v' => $this->foto_atualizada_em?->timestamp ?? 0])
            : null;
    }

    /** Foto, ou o círculo com as iniciais. Sempre devolve uma imagem utilizável em <img> e em colunas de tabela. */
    public function avatarUrl(): string
    {
        return $this->fotoUrl() ?? FotoPaciente::avatarIniciais($this->nome);
    }

    /** Anos completos na data informada (hoje, se não vier nenhuma). Null sem nascimento ou antes dele. */
    public function idade(?CarbonInterface $em = null): ?int
    {
        $nascimento = $this->data_nascimento?->copy()->startOfDay();
        // Compara dias de calendário: o fuso do objeto recebido não pode mudar a conta.
        $em = Carbon::parse(($em ?? Fuso::hoje())->toDateString());

        return $nascimento && $nascimento->lte($em) ? (int) $nascimento->diff($em)->y : null;
    }

    public function idadeTexto(?CarbonInterface $em = null): ?string
    {
        $anos = $this->idade($em);

        return $anos === null ? null : $anos.($anos === 1 ? ' ano' : ' anos');
    }

    /** Número com DDI do Brasil, só dígitos, para o link do WhatsApp. */
    public function telefoneWhatsapp(): ?string
    {
        $d = preg_replace('/\D/', '', (string) $this->telefone);

        if ($d === '') {
            return null;
        }

        return str_starts_with($d, '55') && strlen($d) > 11 ? $d : '55'.$d;
    }

    public function linkWhatsapp(): ?string
    {
        $n = $this->telefoneWhatsapp();

        return $n ? "https://wa.me/{$n}" : null;
    }
}
