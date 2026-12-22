<?php

namespace App\Filament\Clinica\Resources\Estoque\Pages;

use App\Domain\Estoque\CompraFluxo;
use App\Domain\Estoque\EstoqueFluxo;
use App\Domain\Estoque\Models\Compra;
use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Domain\Produtos\Models\Produto;
use App\Filament\Clinica\Resources\Estoque\CompraResource;
use App\Support\Dinheiro;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

class CreateCompra extends CreateRecord
{
    protected static string $resource = CompraResource::class;

    protected static ?string $title = 'Nova compra';

    protected static bool $canCreateAnother = false;

    /** Uma por abertura da tela: salvar duas vezes grava uma compra só. */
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
            return CompraFluxo::registrar([
                'chave' => $this->chave,
                'fornecedor_id' => (int) $data['fornecedor_id'],
                'data' => Carbon::parse($data['data']),
                'nota_numero' => $data['nota_numero'] ?? null,
                'observacoes' => $data['observacoes'] ?? null,
                'pagamento' => [
                    'pago' => (bool) ($data['pago'] ?? true),
                    'vezes' => (int) ($data['vezes'] ?? 1),
                    'primeiro_vencimento' => empty($data['primeiro_vencimento']) ? null : Carbon::parse($data['primeiro_vencimento']),
                    'forma_id' => isset($data['forma_pagamento_id']) ? (int) $data['forma_pagamento_id'] : null,
                ],
                'itens' => array_map(fn (array $i) => [
                    'produto_id' => (int) $i['produto_id'],
                    'quantidade' => (int) $i['quantidade'],
                    'custo' => Dinheiro::doBanco($i['custo']),
                    'conteudo' => filled($i['conteudo'] ?? null) ? Dinheiro::doBanco((string) $i['conteudo']) : null,
                    'lote' => $i['lote'] ?? null,
                    'validade' => empty($i['validade']) ? null : Carbon::parse($i['validade']),
                ], array_values($data['itens'])),
            ], auth()->user());
        } catch (VendaInvalida $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            throw new Halt;
        }
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Salvar compra');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Compra registrada';
    }

    protected function getCreatedNotification(): ?Notification
    {
        $aviso = parent::getCreatedNotification();
        /** @var Compra $compra */
        $compra = $this->getRecord();
        $fora = EstoqueFluxo::ligado() ? $compra->itens->loadMissing('produto')->pluck('produto')->unique('id')
            ->filter(fn (Produto $p) => $p->controla_estoque_desde && ! EstoqueFluxo::conta($p, $compra->data))->pluck('descricao') : collect();

        return $fora->isEmpty() ? $aviso : $aviso?->warning()->seconds(12)
            ->body($fora->join(', ', ' e ').' não entrou no estoque: a compra é de antes do início do controle. Se ainda há na prateleira, use "Contar".');
    }

    protected function getRedirectUrl(): string
    {
        return CompraResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
