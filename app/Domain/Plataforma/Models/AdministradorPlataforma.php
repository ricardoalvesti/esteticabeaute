<?php

namespace App\Domain\Plataforma\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/** Equipe do sistema (quem vende e administra as clínicas). Guard e tabela próprios. */
class AdministradorPlataforma extends Authenticatable implements FilamentUser
{
    use Notifiable;

    protected $table = 'administradores_plataforma';

    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'plataforma';
    }
}
