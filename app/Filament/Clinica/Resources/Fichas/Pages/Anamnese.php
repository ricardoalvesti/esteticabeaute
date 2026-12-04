<?php

namespace App\Filament\Clinica\Resources\Fichas\Pages;

use App\Domain\Fichas\Exceptions\FichaTravada;
use App\Domain\Fichas\FichaFluxo;
use App\Domain\Fichas\Models\Ficha;
use App\Domain\Fichas\Models\FichaModelo;
use App\Filament\Clinica\Resources\Fichas\FichaResource;
use App\Support\Fuso;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/** Anamnese: perguntas em botões grandes, salvas a cada resposta. Só enquanto a ficha é rascunho. */
class Anamnese extends Page
{
    use InteractsWithRecord;

    protected static string $resource = FichaResource::class;

    protected string $view = 'filament.fichas.anamnese';

    public ?array $data = [];

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        if (! $this->ficha()->rascunho()) {
            $this->redirect(FichaResource::getUrl('view', ['record' => $this->record]));

            return;
        }

        $this->form->fill([
            'respostas' => $this->ficha()->respostas ?? [],
            'opcao' => $this->ficha()->opcao,
            'produto' => $this->ficha()->produto_informado ?? [],
        ]);
    }

    public function ficha(): Ficha
    {
        /** @var Ficha $ficha */
        $ficha = $this->getRecord();

        return $ficha;
    }

    public function getTitle(): string|Htmlable
    {
        return $this->ficha()->nome();
    }

    public function getSubheading(): ?string
    {
        $paciente = $this->ficha()->paciente;

        return implode(' · ', array_filter([$paciente->nome, $paciente->idadeTexto(), Fuso::local($this->ficha()->created_at)->format('d/m/Y'), 'salva a cada resposta']));
    }

    public function form(Schema $schema): Schema
    {
        $copia = $this->ficha()->copia_modelo;
        $simNao = [];
        $textos = [];

        foreach ($copia['perguntas'] as $p) {
            $base = "respostas.{$p['id']}";

            if ($p['tipo'] === 'sim_nao') {
                $simNao[] = ToggleButtons::make("{$base}.v")->label($p['texto'])->inline()->live()
                    ->options(['sim' => 'Sim', 'nao' => 'Não', 'nao_sei' => 'Não sei']);
                $simNao[] = TextInput::make("{$base}.detalhe")->hiddenLabel()->placeholder('Conte os detalhes')
                    ->maxLength(300)->live(onBlur: true)->visible(fn (Get $get) => $get("{$base}.v") === 'sim');
            } else {
                $textos[] = Textarea::make("{$base}.v")->label($p['texto'])->rows(2)->maxLength(FichaFluxo::MAX_TEXTO)->live(onBlur: true);
            }
        }

        $opcoes = array_column($copia['opcoes'] ?? [], 'nome');

        return $schema->statePath('data')->components(array_values(array_filter([
            $simNao ? Section::make('Saúde')->icon(Heroicon::OutlinedHeart)->schema($simNao) : null,
            $textos ? Section::make('Histórico e expectativa')->schema($textos) : null,
            $opcoes ? Section::make('Substância')->description('É o que o paciente vai ler no termo.')->schema([
                ToggleButtons::make('opcao')->hiddenLabel()->inline()->live()->options(array_combine($opcoes, $opcoes)),
            ]) : null,
            Section::make('Produto que será usado (opcional)')
                ->description('Com lote e validade preenchidos, o termo registra que o paciente viu a embalagem.')
                ->collapsed(fn () => $this->ficha()->produto_informado === null)
                ->columns(['default' => 1, 'md' => 3])
                ->schema([
                    TextInput::make('produto.nome')->label('Produto')->maxLength(120)->live(onBlur: true)->datalist(FichaModelo::produtosSugeridos($copia)),
                    TextInput::make('produto.lote')->label('Lote')->maxLength(60)->live(onBlur: true),
                    TextInput::make('produto.validade')->label('Validade')->placeholder('mm/aaaa')->maxLength(10)->live(onBlur: true),
                ]),
        ])));
    }

    public function updatedData(): void
    {
        $this->salvar();
    }

    public function salvar(): bool
    {
        try {
            FichaFluxo::salvarRespostas($this->ficha(), $this->data['respostas'] ?? [], $this->data['opcao'] ?? null, $this->data['produto'] ?? null);
        } catch (FichaTravada) {
            Notification::make()->title('Esta ficha já foi assinada')->body('Para corrigir, crie uma nova versão.')->warning()->send();
            $this->redirect(FichaResource::getUrl('view', ['record' => $this->record]));

            return false;
        }

        return true;
    }

    protected function getHeaderActions(): array
    {
        return [
            // Sem navegação SPA: a tela do paciente não tem o menu da equipe.
            Action::make('termo')->label('Continuar para o termo')->icon(Heroicon::OutlinedPencil)
                ->action(function (): void {
                    // Salva o que acabou de ser digitado antes de sair da tela.
                    if ($this->salvar()) {
                        $this->redirect(route('fichas.termo', $this->record->getKey()));
                    }
                }),
            Action::make('fechar')->label('Fechar')->color('gray')
                ->url(fn () => FichaResource::getUrl('view', ['record' => $this->record])),
        ];
    }
}
