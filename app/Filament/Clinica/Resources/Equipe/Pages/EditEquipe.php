<?php

namespace App\Filament\Clinica\Resources\Equipe\Pages;

use App\Domain\Financeiro\Models\Venda;
use App\Domain\Planos\LimitesDoPlano;
use App\Filament\Clinica\Resources\Equipe\EquipeResource;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditEquipe extends EditRecord
{
    protected static string $resource = EquipeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Ninguém exclui a si mesmo: evita a clínica ficar sem administrador por engano.
            DeleteAction::make()->label('Excluir')->hidden(fn () => $this->record->is(auth()->user()))
                // O nome de quem vendeu, recebeu ou estornou é o histórico do Financeiro.
                ->before(function (DeleteAction $action): void {
                    if (Venda::temRegistroDe($this->record)) {
                        Notification::make()->title('Esta pessoa tem registros no Financeiro')->body('Para impedir o acesso sem perder o histórico, desmarque "Pode entrar no sistema".')->danger()->persistent()->send();
                        $action->halt();
                    }
                }),
        ];
    }

    /** Reativar alguém com o plano no limite de usuários ativos não passa. */
    protected function beforeSave(): void
    {
        $vaiAtivar = (bool) ($this->data['ativo'] ?? false) && ! $this->record->ativo;
        $conta = auth()->user()->conta->loadMissing('plano');

        if ($vaiAtivar && LimitesDoPlano::usuariosEsgotado($conta)) {
            Notification::make()->title('Limite de usuários do plano atingido')->body(LimitesDoPlano::mensagemUsuarios($conta))->danger()->persistent()->send();
            $this->halt();
        }
    }

    protected function getRedirectUrl(): string
    {
        return EquipeResource::getUrl('index');
    }
}
