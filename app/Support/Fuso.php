<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * O fuso da aplicação. O banco e o `now()` continuam em UTC; há dois tipos de horário:
 *
 * - **Registro automático** (`created_at`, `assinada_em`, `expira_em`…): grave com `now()`, compare com `now()`
 *   e converta só para mostrar, com `Fuso::local()` ou `->timezone(Fuso::nome())`.
 * - **Dia e hora do relógio** (`data_hora` do atendimento, datas de calendário): é o que a pessoa digitou, já no
 *   horário local. Nunca converta; compare e preencha com `Fuso::agora()` e `Fuso::hoje()`.
 */
class Fuso
{
    public static function nome(): string
    {
        return (string) config('app.fuso');
    }

    /** O que o relógio local marca agora, no mesmo formato dos horários digitados. Não use para registro automático. */
    public static function agora(): Carbon
    {
        return now(self::nome())->shiftTimezone(config('app.timezone'));
    }

    /** O dia local, à meia-noite. */
    public static function hoje(): Carbon
    {
        return self::agora()->startOfDay();
    }

    /** Um registro automático (UTC) no horário local, só para mostrar ou imprimir. Não grave o resultado. */
    public static function local(?CarbonInterface $instante): ?CarbonInterface
    {
        return $instante?->copy()->setTimezone(self::nome());
    }
}
