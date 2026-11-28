<?php

namespace App\Filament\Clinica\Resources\Equipe\Pages;

use App\Domain\Planos\LimitesDoPlano;
use App\Filament\Clinica\Resources\Equipe\EquipeResource;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateEquipe extends CreateRecord
{
    protected static string $resource = EquipeResource::class;

    protected static ?string $title = 'Novo usuário';

    /** Plano no limite de usuários ativos: avisa e volta para a lista. */
    public function mount(): void
    {
        $conta = auth()->user()->conta->loadMissing('plano');

        if (LimitesDoPlano::usuariosEsgotado($conta)) {
            Notification::make()->title('Limite de usuários do plano atingido')->body(LimitesDoPlano::mensagemUsuarios($conta))->danger()->persistent()->send();
            $this->redirect(EquipeResource::getUrl('index'));

            return;
        }

        parent::mount();
    }

    /** O usuário nasce sempre na clínica de quem o cria. */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['conta_id'] = auth()->user()->conta_id;

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return EquipeResource::getUrl('index');
    }
}
