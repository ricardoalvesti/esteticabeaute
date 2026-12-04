<?php

namespace App\Filament\Clinica\Resources\Fichas\Pages;

use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Fichas\Exceptions\FichaInvalida;
use App\Domain\Fichas\Exceptions\FichaTravada;
use App\Domain\Fichas\FichaFluxo;
use App\Domain\Fichas\Models\Ficha;
use App\Domain\Fichas\Models\FichaModelo;
use App\Domain\Fichas\PermissoesFicha;
use App\Domain\Fichas\StatusFicha;
use App\Domain\Fichas\TipoPlano;
use App\Filament\Clinica\Resources\Fichas\FichaResource;
use App\Support\Fuso;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Livewire\Attributes\Locked;

/** Plano de tratamento: o que foi aplicado, onde e com qual produto. Só profissional e administrador. */
class Aplicacao extends Page
{
    use InteractsWithRecord;

    protected static string $resource = FichaResource::class;

    protected string $view = 'filament.fichas.aplicacao';

    #[Locked]
    public ?int $sessao = null;

    public ?array $data = [];

    public function mount(int|string $record): void
    {
        abort_unless(PermissoesFicha::aplica(auth()->user()), 403);

        $this->record = $this->resolveRecord($record);

        if ($this->ficha()->status !== StatusFicha::Assinada || $this->ficha()->tipoPlano() === TipoPlano::Nenhum) {
            $this->redirect(FichaResource::getUrl('view', ['record' => $this->record]));

            return;
        }

        if ($this->porSessoes()) {
            $n = (int) request()->query('sessao');
            $this->sessao = $n >= 1 && $n <= FichaFluxo::MAX_SESSOES ? $n : null;
        }

        if ($this->mostraFormulario()) {
            $this->preencher();
        }
    }

    public function ficha(): Ficha
    {
        /** @var Ficha $ficha */
        $ficha = $this->getRecord();

        return $ficha;
    }

    public function porSessoes(): bool
    {
        return $this->ficha()->tipoPlano() === TipoPlano::Sessoes;
    }

    public function mostraFormulario(): bool
    {
        return ! $this->porSessoes() || $this->sessao !== null;
    }

    public function mapa(): ?MapaAplicacao
    {
        return $this->mostraFormulario() ? $this->ficha()->mapas()->where('sessao', $this->sessao)->first() : null;
    }

    /** @return array<int, ?MapaAplicacao> cartões de sessão, registradas ou não */
    public function sessoes(): array
    {
        $mapas = $this->ficha()->mapas()->orderBy('sessao')->get()->keyBy('sessao');
        $total = max((int) ($this->ficha()->copia_modelo['sessoes_padrao'] ?? 3), (int) $mapas->keys()->max(), 1);

        return collect(range(1, $total))->mapWithKeys(fn ($n) => [$n => $mapas->get($n)])->all();
    }

    private function preencher(): void
    {
        $mapa = $this->mapa();
        $informado = $this->ficha()->produto_informado ?? [];

        $this->form->fill([
            'aplicada_em' => ($mapa?->aplicada_em ?? Fuso::hoje())->format('Y-m-d'),
            'produto' => $mapa ? $mapa->produto : ($informado['nome'] ?? null),
            'lote' => $mapa ? $mapa->lote : ($informado['lote'] ?? null),
            'validade' => $mapa ? $mapa->validade?->format('Y-m-d') : self::data($informado['validade'] ?? null),
            'frasco_unidades' => $mapa?->frasco_unidades,
            'diluente_ml' => $mapa?->diluente_ml,
            'pontos' => $mapa?->pontos ?? [],
            'sexo' => $mapa?->sexo ?? $this->ficha()->paciente->sexo ?? 'f',
            'rastreio' => $mapa?->rastreio,
            'sessao_regiao' => $mapa?->rastreio['sessao']['regiao'] ?? null,
            'sessao_frascos' => $mapa?->rastreio['sessao']['frascos'] ?? null,
            'observacoes' => $mapa?->observacoes,
        ]);
    }

    /** "08/2027" vira o último dia do mês; "31/08/2027" é a própria data. */
    private static function data(?string $texto): ?string
    {
        if (preg_match('#^(\d{2})/(\d{4})$#', (string) $texto, $m) && checkdate((int) $m[1], 1, (int) $m[2])) {
            return Carbon::create((int) $m[2], (int) $m[1], 1)->endOfMonth()->format('Y-m-d');
        }

        if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', (string) $texto, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return "{$m[3]}-{$m[2]}-{$m[1]}";
        }

        return null;
    }

    public function form(Schema $schema): Schema
    {
        $tipo = $this->ficha()->tipoPlano();
        $copia = $this->ficha()->copia_modelo;
        $mapa = $this->mapa();
        $desenho = $mapa?->desenho ?? 'foto';

        return $schema->statePath('data')->components([
            Section::make('Dados do produto')->icon(Heroicon::OutlinedBeaker)
                ->columns(['default' => 1, 'md' => 4])
                ->schema(array_values(array_filter([
                    DatePicker::make('aplicada_em')->label('Data de aplicação')->native(false)->displayFormat('d/m/Y')->required(),
                    TextInput::make('produto')->label('Produto')->maxLength(120)->datalist(FichaModelo::produtosSugeridos($copia)),
                    TextInput::make('lote')->label('Nº do lote')->maxLength(60),
                    DatePicker::make('validade')->label('Validade')->native(false)->displayFormat('d/m/Y'),
                    $tipo === TipoPlano::Unidades ? TextInput::make('frasco_unidades')->label('Unidades no frasco')->numeric()->minValue(1)->maxValue(10000)->columnSpan(['md' => 2]) : null,
                    $tipo === TipoPlano::Unidades ? TextInput::make('diluente_ml')->label('Volume de reconstituição (mL)')->numeric()->minValue(0.1)->maxValue(100)->columnSpan(['md' => 2]) : null,
                    $tipo === TipoPlano::Sessoes ? TextInput::make('sessao_regiao')->label('Região tratada')->maxLength(120)->required()->columnSpan(['md' => 3]) : null,
                    $tipo === TipoPlano::Sessoes ? TextInput::make('sessao_frascos')->label('Nº de frascos / seringas')->numeric()->minValue(0)->maxValue(50)->required() : null,
                ]))),
            Section::make($tipo === TipoPlano::Sessoes ? 'Rosto (opcional)' : 'Plano de tratamento')->icon(Heroicon::OutlinedMapPin)->schema([
                Hidden::make('sexo'),
                Hidden::make('rastreio'),
                ViewField::make('pontos')->view('filament.forms.mapa-pontos')->hiddenLabel()
                    ->viewData(['desenho' => $desenho, 'conjunto' => $mapa?->conjunto_regioes, 'unidade' => $tipo->unidade(), 'escolherSexo' => $mapa !== null || blank($this->ficha()->paciente->sexo), 'rastreioPadrao' => (bool) ($copia['usa_rastreio'] ?? true)]),
                Textarea::make('observacoes')->label('Observações')->rows(2),
            ]),
        ]);
    }

    public function salvar(): void
    {
        $dados = $this->form->getState();

        if ($this->porSessoes()) {
            $dados['rastreio'] = ['sessao' => ['regiao' => $dados['sessao_regiao'] ?? '', 'frascos' => $dados['sessao_frascos'] ?? 0]] + (array) ($dados['rastreio'] ?? []);
        }

        try {
            FichaFluxo::registrarAplicacao($this->ficha(), $dados, auth()->user(), $this->sessao);
        } catch (FichaInvalida|FichaTravada $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        Notification::make()->title('Aplicação salva')->success()->send();

        // Sessões voltam aos cartões; nos outros planos o próximo passo (finalizar) está na tela da ficha.
        $this->redirect(FichaResource::getUrl($this->porSessoes() ? 'aplicacao' : 'view', ['record' => $this->record]));
    }

    public function getTitle(): string|Htmlable
    {
        return $this->ficha()->nome().($this->sessao ? " · {$this->sessao}ª sessão" : ' · aplicação');
    }

    public function getSubheading(): ?string
    {
        $paciente = $this->ficha()->paciente;

        return implode(' · ', array_filter([$paciente->nome, $paciente->idadeTexto(), 'termo assinado em '.Fuso::local($this->ficha()->assinada_em)?->format('d/m/Y H:i')]));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('etiqueta')->label('Fotografar etiqueta')->icon(Heroicon::OutlinedCamera)->color('gray')
                ->visible(fn () => ! $this->porSessoes() && (bool) $this->mapa()?->usaRastreio($this->ficha()->copia_modelo))
                ->schema([
                    Select::make('n')->label('Etiqueta')->options([1 => 'Etiqueta 1', 2 => 'Etiqueta 2', 3 => 'Etiqueta 3', 4 => 'Etiqueta 4'])->default(1)->required()->native(false),
                    FileUpload::make('foto')->label('Foto')->image()->maxSize(8192)->storeFiles(false)->required(),
                ])
                ->action(function (array $data): void {
                    try {
                        FichaFluxo::guardarEtiqueta($this->mapa(), (int) $data['n'], (string) $data['foto']->get(), auth()->user());
                    } catch (InvalidArgumentException|FichaInvalida|FichaTravada $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();

                        return;
                    }

                    Notification::make()->title('Foto da etiqueta salva')->success()->send();
                }),
            Action::make('voltar')->label($this->porSessoes() && $this->sessao ? 'Voltar às sessões' : 'Voltar à ficha')->color('gray')
                ->url(fn () => FichaResource::getUrl($this->porSessoes() && $this->sessao ? 'aplicacao' : 'view', ['record' => $this->record])),
        ];
    }
}
