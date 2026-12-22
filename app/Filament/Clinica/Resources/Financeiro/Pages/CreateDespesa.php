<?php

namespace App\Filament\Clinica\Resources\Financeiro\Pages;

use App\Domain\Financeiro\DespesaFluxo;
use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Filament\Clinica\Resources\Financeiro\DespesaResource;
use App\Support\Dinheiro;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

class CreateDespesa extends CreateRecord
{
    protected static string $resource = DespesaResource::class;

    protected static ?string $title = 'Nova despesa';

    protected static bool $canCreateAnother = false;

    /** Uma por abertura da tela: salvar duas vezes lança uma vez só. */
    #[Locked]
    public string $chave = '';

    public function mount(): void
    {
        $this->chave = (string) Str::uuid();

        parent::mount();
    }

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return DespesaFluxo::lancar([
                'chave' => $this->chave,
                'categoria_id' => (int) $data['categoria_id'],
                'descricao' => $data['descricao'],
                'valor' => Dinheiro::doBanco($data['valor']),
                'vencimento' => Carbon::parse($data['vencimento']),
                'vezes' => (int) ($data['vezes'] ?? 1),
                'fornecedor_id' => $data['fornecedor_id'] ?? null,
                'observacoes' => $data['observacoes'] ?? null,
                'pago' => empty($data['ja_paga']) ? null : ['em' => Carbon::parse($data['pago_em']), 'forma_id' => isset($data['forma_pagamento_id']) ? (int) $data['forma_pagamento_id'] : null],
            ], auth()->user())->first();
        } catch (VendaInvalida $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            throw new Halt;
        }
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Salvar despesa');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Despesa lançada';
    }

    protected function getRedirectUrl(): string
    {
        return DespesaResource::getUrl('index');
    }
}
