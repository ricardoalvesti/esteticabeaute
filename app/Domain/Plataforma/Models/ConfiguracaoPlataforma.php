<?php

namespace App\Domain\Plataforma\Models;

use Illuminate\Database\Eloquent\Model;

/** Configurações do próprio Harmonisys (não de uma clínica), em pares chave e valor. Só o backoffice grava. */
class ConfiguracaoPlataforma extends Model
{
    protected $table = 'configuracoes_plataforma';

    protected $primaryKey = 'chave';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    public static function gravar(string $chave, ?string $valor): void
    {
        self::query()->updateOrCreate(['chave' => $chave], ['valor' => $valor]);
    }
}
