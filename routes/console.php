<?php

use Illuminate\Support\Facades\Schedule;

// Lembretes de sessão e de retorno: gera a fila e envia os e-mails, de hora em hora.
Schedule::command('lembretes:processar')->hourly()->withoutOverlapping();

// Notas fiscais paradas: consulta antes de reenviar.
Schedule::command('es:notas:conferir')->everyFiveMinutes()->withoutOverlapping(10); // a trava não pode durar um dia

// Arquivos enviados e nunca salvos (certificado, por exemplo).
Schedule::command('es:envios:limpar')->everyFifteenMinutes();
