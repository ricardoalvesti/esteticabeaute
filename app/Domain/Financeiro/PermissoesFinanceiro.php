<?php

namespace App\Domain\Financeiro;

use App\Domain\Acesso\PapelUsuario;
use App\Models\User;

/** Quem pode o quê no financeiro. O módulo pode estar desligado no plano; clínica sem plano tem acesso. */
class PermissoesFinanceiro
{
    /** Vender e receber. */
    public static function vende(?User $u): bool
    {
        return in_array($u?->papel, [PapelUsuario::Admin, PapelUsuario::Recepcao], true) && self::contratado($u);
    }

    /** Ver custo, cancelar venda, estornar e configurar formas de pagamento. */
    public static function administra(?User $u): bool
    {
        return (bool) $u?->ehAdmin() && self::contratado($u);
    }

    private static function contratado(User $u): bool
    {
        return (bool) ($u->conta?->plano?->modulo_financeiro ?? true);
    }
}
