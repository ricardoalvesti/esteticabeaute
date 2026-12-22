<?php

namespace App\Console\Commands;

use App\Domain\Fiscal\Jobs\CancelarNota;
use App\Domain\Fiscal\Jobs\ConsultarNota;
use App\Domain\Fiscal\Jobs\EmitirNota;
use App\Support\Rls;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Retoma o que ficou parado: sem resposta, ou fora da fila porque o Redis reiniciou. */
class ConferirNotas extends Command
{
    protected $signature = 'es:notas:conferir';

    protected $description = 'Confere as notas paradas há mais de cinco minutos';

    public function handle(): int
    {
        $antes = now()->subMinutes(5);

        // Varre todas as clínicas, lendo só os números; cada trabalho volta a ficar preso à sua.
        $paradas = Rls::semIsolamento(fn () => DB::table('notas_fiscais')
            ->where('updated_at', '<', $antes)
            ->where(fn ($query) => $query->whereIn('situacao', ['pendente', 'enviando'])
                ->orWhere(fn ($query) => $query->where('situacao', 'autorizada')->whereNotNull('cancelamento_pedido_em')))
            ->get(['id', 'conta_id', 'situacao']));

        foreach ($paradas as $nota) {
            match ($nota->situacao) {
                'pendente' => EmitirNota::dispatch($nota->conta_id, $nota->id),
                'enviando' => ConsultarNota::dispatch($nota->conta_id, $nota->id),
                default => CancelarNota::dispatch($nota->conta_id, $nota->id),
            };
        }

        return self::SUCCESS;
    }
}
