<?php

namespace App\Models;

use App\Domain\Acesso\DocumentoProfissional;
use App\Domain\Acesso\PapelUsuario;
use App\Domain\Contas\Models\Conta;
use App\Domain\Planos\LimitesDoPlano;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements FilamentUser
{
    use HasFactory, Notifiable;

    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'papel' => PapelUsuario::class,
            'ativo' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Limite de usuários ativos do plano: vale ao criar e ao reativar.
        static::saving(function (self $user) {
            if (! $user->conta_id || ! $user->ativo || ($user->exists && ! $user->isDirty('ativo'))) {
                return;
            }

            LimitesDoPlano::garantirUsuario(Conta::with('plano')->find($user->conta_id));
        });
    }

    public function conta(): BelongsTo
    {
        return $this->belongsTo(Conta::class);
    }

    public function documento(): ?string
    {
        return DocumentoProfissional::montar($this->conselho, $this->conselho_numero, $this->cpf);
    }

    public function ehAdmin(): bool
    {
        return $this->papel === PapelUsuario::Admin;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'clinica' && $this->ativo && $this->conta_id !== null;
    }
}
