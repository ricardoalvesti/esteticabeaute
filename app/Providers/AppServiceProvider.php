<?php

namespace App\Providers;

use App\Domain\Contas\ContaAtual;
use App\Notifications\RedefinirSenha;
use App\Support\Rls;
use Filament\Auth\Notifications\ResetPassword;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // `scoped`: o Octane cria uma instância nova por requisição, então a clínica não vaza entre requisições.
        $this->app->scoped(ContaAtual::class);

        // E-mail do "Esqueci minha senha" com o texto e o visual do Harmonisys.
        $this->app->bind(ResetPassword::class, RedefinirSenha::class);
    }

    public function boot(): void
    {
        $this->zerarClinicaDoBanco();
    }

    /**
     * A conexão com o banco persiste entre requisições (Octane) e jobs (Horizon). A clínica definida no banco
     * (RLS) é zerada no começo e no fim de cada um, para nunca sobrar a de outra requisição.
     */
    private function zerarClinicaDoBanco(): void
    {
        $limpar = static function (): void {
            try {
                Rls::limpar();
            } catch (\Throwable) {
                // Sem banco disponível não há clínica a zerar.
            }
        };

        foreach ([JobProcessing::class, JobProcessed::class, JobFailed::class, JobExceptionOccurred::class] as $evento) {
            Event::listen($evento, $limpar);
        }

        if (class_exists(\Laravel\Octane\Events\RequestReceived::class)) {
            Event::listen(\Laravel\Octane\Events\RequestReceived::class, $limpar);
            Event::listen(\Laravel\Octane\Events\RequestTerminated::class, $limpar);
        }
    }
}
