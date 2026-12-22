<?php

namespace App\Filament\Clinica\Resources\Fichas\Pages;

use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Aplicacao\ProdutoDaFicha;
use App\Domain\Fichas\Exceptions\FichaInvalida;
use App\Domain\Fichas\Exceptions\FichaTravada;
use App\Domain\Fichas\FichaFluxo;
use App\Domain\Fichas\Models\Ficha;
use App\Domain\Fichas\Models\FichaModelo;
use App\Domain\Fichas\PermissoesFicha;
use App\Domain\Fichas\StatusFicha;
use App\Domain\Fichas\TipoPlano;
use App\Filament\Clinica\Resources\Estoque\Acoes\EstoqueAviso;
use App\Filament\Clinica\Resources\Fichas\Concerns\GerenciaMapa;
use App\Filament\Clinica\Resources\Fichas\FichaResource;
use App\Support\Fuso;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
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
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** Plano de tratamento: o que foi aplicado, onde e com qual produto. Só profissional e administrador. */
class Aplicacao extends Page
{
    use GerenciaMapa;
    use InteractsWithRecord;
    use WithFileUploads;

    /** Fotos novas das etiquetas, por lote (1 a 4); vão para o disco ao salvar. */
    public array $fotosLote = [];

    /** Foto do rosto do paciente (quando o modelo marca os pontos sobre ela). */
    public $fotoRosto = null;

    /** Fotos do procedimento recém-enviadas. */
    public array $fotosNovas = [];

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
            'validade' => $mapa ? $mapa->validade?->format('Y-m-d') : ProdutoDaFicha::validade($informado['validade'] ?? null),
            'frasco_unidades' => $mapa?->frasco_unidades,
            'diluente_ml' => $mapa?->diluente_ml,
            'pontos' => $mapa?->pontos ?? [],
            'sexo' => $mapa?->sexo ?? $this->ficha()->paciente->sexo ?? 'f',
            'rastreio' => $mapa?->rastreio,
            'sessao_regiao' => $mapa?->rastreio['sessao']['regiao'] ?? null,
            'sessao_frascos' => $mapa?->rastreio['sessao']['frascos'] ?? null,
            'observacoes' => $mapa?->observacoes,
            'foto_fundo_path' => $mapa?->foto_fundo_path,
            'tracos' => $mapa?->tracos ?? [],
            'fotos' => $mapa?->fotos ?? [],
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $tipo = $this->ficha()->tipoPlano();
        $copia = $this->ficha()->copia_modelo;
        $mapa = $this->mapa();
        $desenho = $mapa?->desenho ?? (($copia['mapa_fundo'] ?? 'clinica') === 'vetor' ? 'vetor' : 'foto');

        return $schema->statePath('data')->components([
            Section::make('Dados do produto')->icon(Heroicon::OutlinedBeaker)
                ->columns(['default' => 1, 'md' => 4])
                ->schema(array_values(array_filter([
                    DatePicker::make('aplicada_em')->label('Data de aplicação')->native(false)->displayFormat('d/m/Y')->required(),
                    // Em mL com rastreio ligado, produto e lote vêm das etiquetas de baixo (um por lote).
                    TextInput::make('produto')->label('Produto')->maxLength(120)->datalist(FichaModelo::produtosSugeridos($copia))
                        ->live(onBlur: true)->afterStateUpdated(EstoqueAviso::sugerirLote($tipo->unidade()))->hidden(fn () => $this->produtoPelasEtiquetas()),
                    TextInput::make('lote')->label('Nº do lote')->maxLength(60)->hidden(fn () => $this->produtoPelasEtiquetas()),
                    DatePicker::make('validade')->label('Validade')->native(false)->displayFormat('d/m/Y')->hidden(fn () => $this->produtoPelasEtiquetas()),
                    $tipo === TipoPlano::Unidades ? TextInput::make('frasco_unidades')->label('Unidades no frasco')->numeric()->minValue(1)->maxValue(10000)->columnSpan(['md' => 2]) : null,
                    $tipo === TipoPlano::Unidades ? TextInput::make('diluente_ml')->label('Volume de reconstituição (mL)')->numeric()->minValue(0.1)->maxValue(100)->columnSpan(['md' => 2]) : null,
                    $tipo === TipoPlano::Sessoes ? TextInput::make('sessao_regiao')->label('Região tratada')->maxLength(120)->required()->columnSpan(['md' => 3]) : null,
                    $tipo === TipoPlano::Sessoes ? TextInput::make('sessao_frascos')->label('Nº de frascos / seringas')->numeric()->minValue(0)->maxValue(50)->required() : null,
                ]))),
            Section::make($tipo === TipoPlano::Sessoes && $this->ficha()->usaMapa() ? 'Rosto (opcional)' : 'Plano de tratamento')->icon(Heroicon::OutlinedMapPin)->schema([
                Hidden::make('sexo'),
                Hidden::make('rastreio'),
                Hidden::make('foto_fundo_path'),
                Hidden::make('tracos'),
                Hidden::make('fotos'),
                ViewField::make('pontos')->view('filament.forms.mapa-pontos')->hiddenLabel()
                    ->viewData(fn (): array => ['semMapa' => ! $this->ficha()->usaMapa(), 'desenho' => $desenho, 'conjunto' => $mapa?->conjunto_regioes, 'unidade' => $tipo->unidade(), 'escolherSexo' => $mapa !== null || blank($this->ficha()->paciente->sexo), 'rastreioPadrao' => (bool) ($copia['usa_rastreio'] ?? true), 'fotosLote' => ! $this->porSessoes(), 'instrumento' => $copia['instrumento'] ?? 'ambos',
                        'pedeFundo' => $desenho === 'foto' && ($copia['mapa_fundo'] ?? null) === 'paciente', 'fundoUrl' => $this->urlImagem($this->data['foto_fundo_path'] ?? null),
                        'permiteDesenho' => $desenho === 'foto' && ! empty($copia['permite_desenho']), 'permiteFotos' => ! empty($copia['permite_fotos']),
                        'fotosSalvasMapa' => collect($this->data['fotos'] ?? [])->map(fn ($f) => ['url' => $this->urlImagem($f['p'] ?? null), 'rotulo' => $f['rotulo'] ?? 'outra'])->all(), 'fotosSalvas' => $this->fotosSalvas()]),
                Textarea::make('observacoes')->label('Observações')->rows(2),
            ]),
        ]);
    }

    public function urlImagem(?string $caminho): ?string
    {
        return $caminho ? route('fichas.imagem', ['id' => $this->ficha()->id, 'p' => $caminho]) : null;
    }

    public function updatedFotoRosto(): void
    {
        $this->validate(['fotoRosto' => ['required', 'image', 'max:12288']], [], ['fotoRosto' => 'foto do rosto']);

        try {
            $this->data['foto_fundo_path'] = FichaFluxo::guardarImagemMapa($this->ficha(), (string) $this->fotoRosto->get(), auth()->user());
        } catch (InvalidArgumentException|FichaInvalida|FichaTravada $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }

        $this->fotoRosto = null;
    }

    public function updatedFotosNovas(): void
    {
        $this->validate(['fotosNovas.*' => ['image', 'max:12288']], [], ['fotosNovas.*' => 'foto']);
        $fotos = $this->data['fotos'] ?? [];

        foreach ($this->fotosNovas as $foto) {
            if (count($fotos) >= MapaAplicacao::MAX_FOTOS) {
                Notification::make()->title('Limite de '.MapaAplicacao::MAX_FOTOS.' fotos.')->warning()->send();
                break;
            }

            try {
                $fotos[] = ['p' => FichaFluxo::guardarImagemMapa($this->ficha(), (string) $foto->get(), auth()->user()), 'rotulo' => $fotos ? 'depois' : 'antes'];
            } catch (InvalidArgumentException|FichaInvalida|FichaTravada $e) {
                Notification::make()->title($e->getMessage())->danger()->send();
            }
        }

        $this->data['fotos'] = $fotos;
        $this->fotosNovas = [];
    }

    public function rotularFoto(int $i, string $rotulo): void
    {
        if (isset($this->data['fotos'][$i]) && array_key_exists($rotulo, MapaAplicacao::ROTULOS_FOTO)) {
            $this->data['fotos'][$i]['rotulo'] = $rotulo;
        }
    }

    public function removerFoto(int $i): void
    {
        $fotos = $this->data['fotos'] ?? [];
        unset($fotos[$i]);
        $this->data['fotos'] = array_values($fotos);
    }

    /** Em mL com rastreio ligado, os campos de produto do topo somem: cada lote fica nas etiquetas. */
    public function produtoPelasEtiquetas(): bool
    {
        if ($this->ficha()->tipoPlano() !== TipoPlano::Volume) {
            return false;
        }

        $mostrar = $this->data['rastreio']['mostrar'] ?? null;

        return (bool) ($mostrar ?? $this->ficha()->copia_modelo['usa_rastreio'] ?? true);
    }

    /** @return array<int, string> endereço da foto já salva de cada lote */
    public function fotosSalvas(): array
    {
        $mapa = $this->mapa();

        return collect($mapa?->fotos_etiquetas ?? [])
            ->mapWithKeys(fn ($c, $n) => [(int) $n => route('fichas.etiqueta', [$this->ficha()->id, $mapa->id, $n]).'?v='.$mapa->updated_at->timestamp])
            ->all();
    }

    public function salvar(): void
    {
        $this->validate(['fotosLote.*' => ['nullable', 'image', 'max:8192']], [], ['fotosLote.*' => 'foto do lote']);

        $dados = $this->form->getState();

        if ($this->porSessoes()) {
            $dados['rastreio'] = ['sessao' => ['regiao' => $dados['sessao_regiao'] ?? '', 'frascos' => $dados['sessao_frascos'] ?? 0]] + (array) ($dados['rastreio'] ?? []);
        }

        if ($this->produtoPelasEtiquetas()) {
            $primeira = collect($dados['rastreio']['etiquetas'] ?? [])->first(fn ($e) => filled($e['produto'] ?? null));
            $dados['produto'] = $primeira['produto'] ?? null;
            $dados['lote'] = $primeira['lote'] ?? null;
            $dados['validade'] = null;
        }

        try {
            $mapa = FichaFluxo::registrarAplicacao($this->ficha(), $dados, auth()->user(), $this->sessao);

            foreach ($this->fotosLote as $n => $foto) {
                if ($foto instanceof TemporaryUploadedFile) {
                    FichaFluxo::guardarEtiqueta($mapa, (int) $n, (string) $foto->get(), auth()->user());
                }
            }

            $this->fotosLote = [];
        } catch (InvalidArgumentException|FichaInvalida|FichaTravada $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        EstoqueAviso::doMapa(Notification::make()->title('Aplicação salva')->success(), $mapa)->send();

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
            Action::make('voltar')->label($this->porSessoes() && $this->sessao ? 'Voltar às sessões' : 'Voltar à ficha')->color('gray')
                ->url(fn () => FichaResource::getUrl($this->porSessoes() && $this->sessao ? 'aplicacao' : 'view', ['record' => $this->record])),
        ];
    }
}
