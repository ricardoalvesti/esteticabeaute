<?php

namespace App\Domain\Portal\Models;

use App\Domain\Contas\Models\Conta;
use App\Domain\Pacientes\Models\Paciente;
use App\Support\Rls;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Link de acesso do paciente ao portal. NÃO usa o escopo de clínica de propósito: a busca pelo token
 * acontece antes de saber a clínica. O token em si nunca é guardado, só o hash (sha256).
 */
class PortalAcesso extends Model
{
    protected $table = 'portal_acessos';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'expira_em' => 'datetime',
            'ultimo_acesso_em' => 'datetime',
            'revogado_em' => 'datetime',
        ];
    }

    /**
     * Emite um novo link e revoga os anteriores do paciente.
     *
     * @return array{acesso: self, token: string}
     */
    public static function emitir(Paciente $paciente, int $dias = 30, ?int $criadoPor = null): array
    {
        static::query()->where('paciente_id', $paciente->id)->whereNull('revogado_em')->update(['revogado_em' => now()]);

        $token = Str::random(48);

        $acesso = static::create([
            'conta_id' => $paciente->conta_id,
            'paciente_id' => $paciente->id,
            'token_hash' => self::hash($token),
            'expira_em' => now()->addDays($dias),
            'criado_por' => $criadoPor,
        ]);

        return ['acesso' => $acesso, 'token' => $token];
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Busca antes de saber a clínica: única consulta feita sem o isolamento por clínica (o token é o segredo). */
    public static function porToken(string $token): ?self
    {
        return Rls::semIsolamento(fn () => static::query()->where('token_hash', self::hash($token))->first());
    }

    public static function porId(int $id): ?self
    {
        return Rls::semIsolamento(fn () => static::query()->find($id));
    }

    public function registrarAcesso(): void
    {
        Rls::semIsolamento(fn () => $this->update(['ultimo_acesso_em' => now()]));
    }

    public static function url(string $token): string
    {
        return route('portal.entrar', ['token' => $token]);
    }

    /** Vale agora? Não revogado, não vencido, clínica com acesso liberado e paciente ativo que autorizou os dados. */
    public function valido(): bool
    {
        if ($this->revogado_em !== null || $this->expira_em->isPast()) {
            return false;
        }

        $conta = $this->conta;
        $paciente = Rls::semIsolamento(fn () => Paciente::withoutGlobalScopes()->find($this->paciente_id));

        return $conta !== null && $conta->permiteAcesso()
            && $paciente !== null && ! $paciente->trashed() && $paciente->ativo && $paciente->aceite_lgpd_em !== null;
    }

    public function revogar(): void
    {
        $this->update(['revogado_em' => now()]);
    }

    public function conta(): BelongsTo
    {
        return $this->belongsTo(Conta::class);
    }
}
