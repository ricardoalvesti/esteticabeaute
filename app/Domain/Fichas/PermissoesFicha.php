<?php

namespace App\Domain\Fichas;

use App\Domain\Acesso\PapelUsuario;
use App\Models\User;

/** Quem pode o quê nas fichas (dados de saúde). */
class PermissoesFicha
{
    /** Criar a ficha, preencher a anamnese, colher a assinatura e ver o conteúdo. */
    public static function atende(?User $u): bool
    {
        if (! $u) {
            return false;
        }

        return self::aplica($u) || ($u->papel === PapelUsuario::Recepcao && (bool) $u->conta?->fichas_recepcao_preenche);
    }

    /** Registrar a aplicação e finalizar. */
    public static function aplica(?User $u): bool
    {
        return in_array($u?->papel, [PapelUsuario::Admin, PapelUsuario::Profissional], true);
    }
}
