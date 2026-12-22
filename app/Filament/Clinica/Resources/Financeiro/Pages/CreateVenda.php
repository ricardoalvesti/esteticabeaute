<?php

namespace App\Filament\Clinica\Resources\Financeiro\Pages;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Financeiro\TipoItem;
use App\Domain\Financeiro\VendaFluxo;
use App\Domain\Pacientes\Models\Paciente;
use App\Filament\Clinica\Resources\Estoque\Acoes\EstoqueAviso;
use App\Filament\Clinica\Resources\Financeiro\VendaResource;
use App\Support\Dinheiro;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

/** Nova venda. Vinda de um atendimento, já traz paciente, item, preço e profissional: falta só a forma de pagamento. */
class CreateVenda extends CreateRecord
{
    protected static string $resource = VendaResource::class;

    protected static ?string $title = 'Nova venda';

    protected static bool $canCreateAnother = false;

    #[Locked]
    public ?int $atendimentoId = null;

    #[Locked]
    public ?int $pacienteInicial = null;

    /** Uma por abertura da tela: salvar duas vezes grava uma venda só. */
    #[Locked]
    public string $chave = '';

    public function mount(): void
    {
        $this->chave = (string) Str::uuid();
        $atendimento = Atendimento::with('vendaAtiva')->find((int) request()->query('atendimento'));

        if ($atendimento?->vendaAtiva) {
            $this->redirect(VendaResource::getUrl('view', ['record' => $atendimento->vendaAtiva]));
        }

        $this->atendimentoId = $atendimento?->id;
        $this->pacienteInicial = $atendimento?->paciente_id ?? Paciente::find((int) request()->query('paciente'))?->id;

        parent::mount();
    }

    /** @return array<string, mixed> */
    public function itemInicial(): array
    {
        $atendimento = $this->atendimentoId ? Atendimento::with(['procedimento', 'sessao'])->find($this->atendimentoId) : null;

        // O procedimento já saiu do pacote: aqui só se cobra o que for à parte.
        if ($atendimento?->sessao) {
            return ['tipo' => TipoItem::Produto->value, 'cadastro_id' => null, 'quantidade' => 1, 'preco' => null, 'profissional_id' => $atendimento->profissional_id];
        }

        $preco = $atendimento?->procedimento?->preco;

        return [
            'tipo' => TipoItem::Procedimento->value,
            'cadastro_id' => $atendimento?->procedimento?->id,
            'quantidade' => 1,
            // O Filament não formata os campos do item inicial: vai já como a tela mostra.
            'preco' => $preco === null ? null : Dinheiro::paraCampo(Dinheiro::doBanco($preco)),
            'profissional_id' => $atendimento?->profissional_id,
        ];
    }

    protected function handleRecordCreation(array $data): Model
    {
        $valor = fn ($v) => $v instanceof BackedEnum ? $v->value : $v;
        $dia = fn (string $campo) => empty($data[$campo]) ? null : Carbon::parse($data[$campo]);

        try {
            return VendaFluxo::registrar([
                'chave' => $this->chave,
                'paciente_id' => (int) $data['paciente_id'],
                'atendimento_id' => $this->atendimentoId,
                'data' => $dia('data'),
                'desconto' => Dinheiro::doBanco($data['desconto'] ?? null),
                'observacoes' => $data['observacoes'] ?? null,
                'itens' => array_map(fn (array $i) => [
                    'tipo' => $valor($i['tipo']),
                    'id' => (int) $i['cadastro_id'],
                    'quantidade' => (int) $i['quantidade'],
                    'preco' => Dinheiro::doBanco($i['preco']),
                    'profissional_id' => $i['profissional_id'] ?? null,
                ], array_values($data['itens'])),
                'condicao' => $valor($data['condicao']),
                'forma_pagamento_id' => $data['forma_pagamento_id'] ?? null,
                'sinal' => Dinheiro::doBanco($data['sinal'] ?? null),
                'vezes' => (int) ($data['vezes'] ?? 1),
                'primeiro_vencimento' => $dia('primeiro_vencimento'),
            ], auth()->user());
        } catch (VendaInvalida $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            throw new Halt;
        }
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Salvar venda');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        /** @var Venda $venda */
        $venda = $this->getRecord();

        return $venda->quitada() ? 'Venda registrada e paga' : 'Venda registrada';
    }

    protected function getCreatedNotification(): ?Notification
    {
        /** @var Venda $venda */
        $venda = $this->getRecord();

        return ($aviso = parent::getCreatedNotification()) ? EstoqueAviso::daVenda($aviso, $venda) : null;
    }

    protected function getRedirectUrl(): string
    {
        return VendaResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
