<?php

namespace App\Filament\Plataforma\Resources\Clinicas\Pages;

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Contas\Models\Conta;
use App\Filament\Plataforma\Resources\Clinicas\ClinicaResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateClinica extends CreateRecord
{
    protected static string $resource = ClinicaResource::class;

    protected static ?string $title = 'Nova clínica';

    /** Cria a clínica e o administrador do primeiro acesso na mesma transação. */
    protected function handleRecordCreation(array $data): Model
    {
        $admin = $this->form->getRawState();

        return DB::transaction(function () use ($data, $admin) {
            $conta = Conta::create($data);

            User::create([
                'conta_id' => $conta->id,
                'name' => $admin['admin_nome'],
                'email' => $admin['admin_email'],
                'password' => $admin['admin_senha'],
                'papel' => PapelUsuario::Admin,
                'ativo' => true,
            ]);

            return $conta;
        });
    }

    protected function getRedirectUrl(): string
    {
        return ClinicaResource::getUrl('index');
    }
}
