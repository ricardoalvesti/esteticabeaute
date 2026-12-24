<?php

use Illuminate\Support\Facades\Process;

// O composer.json ignora o aviso GHSA-84qc-g7hh-cwgg do openspout, que só atinge a LEITURA de planilhas.
// Se este teste falhar, alguém passou a ler XLSX/ODS: atualize para o openspout 5.16.1+ antes de liberar.
it('nenhum código usa o leitor de planilhas do openspout', function () {
    // grep em vez de abrir arquivo por arquivo: são milhares e o teste ficava minutos parado.
    $busca = Process::path(base_path())->run(['grep', '-rlE', '--include=*.php', 'OpenSpout\\\\Reader\b', 'app', 'config', 'database', 'routes', 'vendor/filament']);
    $leitores = array_values(array_filter(explode("\n", $busca->output())));

    // Código 1 do grep = nada encontrado; qualquer outro indica que a busca não rodou como devia.
    expect($busca->exitCode())->toBeIn([0, 1]);
    expect($leitores)->toBe([]);
});
