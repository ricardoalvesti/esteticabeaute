<?php

namespace App\Domain\Planos;

use App\Domain\Contas\Models\Conta;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Planos\Exceptions\LimiteDoPlanoAtingido;
use App\Models\User;

/**
 * Limites do plano contratado (usuários ativos e pacientes). Limite vazio = ilimitado; clínica sem plano
 * (ex.: em teste) também não tem limite, até o comercial definir o plano no backoffice.
 * Os valores são sempre lidos do plano na hora: mudar o plano vale na hora, sem reiniciar nada.
 * Os usos são contados dentro da clínica ativa (escopo e RLS), então chame sob a própria clínica.
 */
class LimitesDoPlano
{
    public static function limiteUsuarios(?Conta $conta): ?int
    {
        return $conta?->plano?->limite_usuarios;
    }

    public static function limitePacientes(?Conta $conta): ?int
    {
        return $conta?->plano?->limite_pacientes;
    }

    public static function usoUsuarios(Conta $conta): int
    {
        return User::query()->where('conta_id', $conta->id)->where('ativo', true)->count();
    }

    public static function usoPacientes(Conta $conta): int
    {
        return Paciente::query()->where('conta_id', $conta->id)->count();
    }

    public static function usuariosEsgotado(?Conta $conta): bool
    {
        $limite = self::limiteUsuarios($conta);

        return $conta && $limite !== null && self::usoUsuarios($conta) >= $limite;
    }

    public static function pacientesEsgotado(?Conta $conta): bool
    {
        $limite = self::limitePacientes($conta);

        return $conta && $limite !== null && self::usoPacientes($conta) >= $limite;
    }

    public static function garantirUsuario(?Conta $conta): void
    {
        if (self::usuariosEsgotado($conta)) {
            throw new LimiteDoPlanoAtingido(self::mensagemUsuarios($conta));
        }
    }

    public static function garantirPaciente(?Conta $conta): void
    {
        if (self::pacientesEsgotado($conta)) {
            throw new LimiteDoPlanoAtingido(self::mensagemPacientes($conta));
        }
    }

    public static function mensagemUsuarios(Conta $conta): string
    {
        return "O plano {$conta->plano->nome} permite até ".self::limiteUsuarios($conta).' usuários ativos. Desative alguém da equipe ou fale com o suporte Harmonisys para ampliar o plano.';
    }

    public static function mensagemPacientes(Conta $conta): string
    {
        return "O plano {$conta->plano->nome} permite até ".self::limitePacientes($conta).' pacientes. Fale com o suporte Harmonisys para ampliar o plano.';
    }

    /** Frase de uso para as listas ("Você usa 12 de 300 pacientes"). Vazia se ilimitado. */
    public static function resumoPacientes(?Conta $conta): ?string
    {
        $limite = self::limitePacientes($conta);

        return $limite === null ? null : 'Você usa '.self::usoPacientes($conta)." de {$limite} pacientes do plano {$conta->plano->nome}.";
    }

    public static function resumoUsuarios(?Conta $conta): ?string
    {
        $limite = self::limiteUsuarios($conta);

        return $limite === null ? null : 'Você usa '.self::usoUsuarios($conta)." de {$limite} usuários ativos do plano {$conta->plano->nome}.";
    }
}
