<?php

use Illuminate\Support\Facades\Schedule;

// Lembretes de sessão e de retorno: gera a fila e envia os e-mails, de hora em hora.
Schedule::command('lembretes:processar')->hourly()->withoutOverlapping();
