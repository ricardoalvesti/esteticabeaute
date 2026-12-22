<?php

namespace App\Domain\Cofre\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Um segredo selado. Grava-se só por Cofre; trocar revoga o anterior. */
class Credencial extends Model
{
    use PertenceAConta;

    public const CERTIFICADO = 'certificado';

    public const CSC = 'csc';

    protected $table = 'credenciais_fiscais';

    protected $guarded = ['id', 'conta_id'];

    protected $hidden = ['selado'];

    protected function casts(): array
    {
        return ['valido_ate' => 'date', 'revogada_em' => 'datetime'];
    }

    public function scopeAtivas(Builder $query): Builder
    {
        return $query->whereNull('revogada_em');
    }

    public static function ativa(string $tipo): ?self
    {
        return static::query()->ativas()->where('tipo', $tipo)->latest('id')->first();
    }
}
