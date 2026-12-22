<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;

/** Arquivos escolhidos e nunca salvos (um certificado, por exemplo) não ficam no disco. */
class LimparEnvios extends Command
{
    protected $signature = 'es:envios:limpar';

    protected $description = 'Apaga envios temporários com mais de uma hora';

    public function handle(): int
    {
        $disco = FileUploadConfiguration::storage();
        $antes = now()->subHour()->timestamp;

        foreach ($disco->allFiles(FileUploadConfiguration::path()) as $arquivo) {
            if ($disco->lastModified($arquivo) < $antes) {
                $disco->delete($arquivo);
            }
        }

        return self::SUCCESS;
    }
}
