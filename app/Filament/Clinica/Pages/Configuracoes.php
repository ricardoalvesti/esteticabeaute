<?php

namespace App\Filament\Clinica\Pages;

use App\Domain\Contas\LogoDaClinica;
use App\Domain\Contas\Models\Conta;
use App\Filament\Clinica\Concerns\EmConfiguracoes;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use UnitEnum;

/** Entrada das configurações: a logo que sai nos documentos. As outras telas estão na lista ao lado. */
class Configuracoes extends Page
{
    use EmConfiguracoes, WithFileUploads;

    protected string $view = 'filament.pages.configuracoes';

    protected static ?string $slug = 'configuracoes';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Administração';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Configurações';

    protected static ?string $title = 'Logo da clínica';

    public string $usar = 'sistema';

    /** @var TemporaryUploadedFile|null */
    public $arquivo = null;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->ehAdmin();
    }

    /** No menu, continua marcado em qualquer tela de configuração. */
    public static function getNavigationItemActiveRoutePattern(): string|array
    {
        return collect(self::telasDeConfiguracao())->flatMap(fn (array $telas) => array_keys($telas))
            ->map(fn (string $tela) => is_subclass_of($tela, Page::class) ? $tela::getRouteName() : $tela::getRouteBaseName().'.*')
            ->all();
    }

    public function getSubheading(): string
    {
        return 'Aparece nos documentos em PDF, antes do nome da clínica.';
    }

    public function mount(): void
    {
        $this->usar = $this->conta()->usa_logo_propria ? 'clinica' : 'sistema';
    }

    /** Confere assim que a pessoa escolhe, para ela ver o resultado antes de salvar. */
    public function updatedArquivo(): void
    {
        if ($this->nova() !== null) {
            $this->usar = 'clinica';
        }
    }

    public function salvar(): void
    {
        abort_unless(static::canAccess(), 403);

        if ($this->usar !== 'clinica') {
            $this->conta()->update(['usa_logo_propria' => false]);
        } elseif ($this->arquivo) {
            if ($this->nova() === null) {
                return;
            }

            LogoDaClinica::salvar($this->conta(), (string) $this->arquivo->get());
            $this->descartarArquivo();
        } elseif ($this->conta()->logo_path) {
            $this->conta()->update(['usa_logo_propria' => true]);
        } else {
            Notification::make()->title('Escolha a imagem da logo.')->warning()->send();

            return;
        }

        Notification::make()->title('Logo salva')->success()->send();
    }

    public function remover(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->descartarArquivo();
        LogoDaClinica::remover($this->conta());
        $this->usar = 'sistema';

        Notification::make()->title('Logo removida')->success()->send();
    }

    /** A imagem recém-escolhida, já conferida; se não servir, avisa e descarta. */
    private function nova(): ?string
    {
        if (! $this->arquivo) {
            return null;
        }

        try {
            throw_if($this->arquivo->getSize() > LogoDaClinica::MAX_BYTES, new InvalidArgumentException('A imagem passa de 2 MB. Envie uma menor.'));

            return LogoDaClinica::embutir(LogoDaClinica::preparar((string) $this->arquivo->get()));
        } catch (InvalidArgumentException $e) {
            $this->descartarArquivo();
            Notification::make()->title($e->getMessage())->danger()->send();

            return null;
        }
    }

    private function descartarArquivo(): void
    {
        $this->arquivo?->delete();
        $this->arquivo = null;
    }

    private function conta(): Conta
    {
        return auth()->user()->conta;
    }

    protected function getViewData(): array
    {
        $propria = $this->nova() ?? LogoDaClinica::propria($this->conta());
        $padrao = LogoDaClinica::doSistema();

        return [
            'conta' => $this->conta(),
            'propria' => $propria,
            'padrao' => $padrao,
            'emUso' => $this->usar === 'clinica' && $propria ? $propria : $padrao,
        ];
    }
}
