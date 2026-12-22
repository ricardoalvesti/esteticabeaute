<?php

namespace App\Filament\Clinica\Pages;

use App\Domain\Cofre\Cofre;
use App\Domain\Cofre\Models\Credencial;
use App\Domain\Cofre\SegredoIndisponivel;
use App\Domain\Contas\ContaAtual;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Domain\Fiscal\Certificado;
use App\Domain\Fiscal\Jobs\TestarEmissorNacional;
use App\Domain\Fiscal\Models\ConfiguracaoFiscal as Dados;
use App\Domain\Fiscal\NotaInvalida;
use App\Filament\Clinica\Componentes\CamposFiscais;
use App\Rules\CnpjValido;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Cache;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

/** Dados para emitir nota e o certificado digital. Só o administrador. */
class ConfiguracaoFiscal extends Page implements HasSchemas
{
    use InteractsWithSchemas;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Administração';

    protected static ?int $navigationSort = 7;

    protected static ?string $navigationLabel = 'Configuração fiscal';

    protected static ?string $title = 'Configuração fiscal';

    protected static ?string $slug = 'configuracao-fiscal';

    protected string $view = 'filament.pages.configuracao-fiscal';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return PermissoesFinanceiro::administra(auth()->user());
    }

    public function mount(): void
    {
        $this->form->fill(Dados::atual()->attributesToArray());
    }

    public function form(Schema $schema): Schema
    {
        $texto = fn (string $nome, string $rotulo, int $max) => TextInput::make($nome)->label($rotulo)->maxLength($max);

        return $schema->statePath('data')->components([
            Section::make('Empresa')->icon(Heroicon::OutlinedBuildingOffice)->columns(['default' => 1, 'md' => 2])->schema([
                $texto('razao_social', 'Razão social', 150),
                $texto('cnpj', 'CNPJ', 18)->rules([new CnpjValido]),
                $texto('inscricao_municipal', 'Inscrição municipal', 30)->helperText('Para a nota de serviço. No Emissor Nacional, se a nota voltar com o erro E0120, deixe vazio.'),
                $texto('inscricao_estadual', 'Inscrição estadual', 30)->helperText('Para a nota de produto.'),
                Select::make('regime')->label('Regime tributário')->options(Dados::REGIMES)->native(false),
                TextInput::make('aliquota_iss')->label('Alíquota de ISS padrão')->numeric()->minValue(0)->maxValue(5)->step(0.01)->suffix('%'),
            ]),
            Section::make('Endereço')->icon(Heroicon::OutlinedMapPin)->columns(['default' => 1, 'md' => 2])->schema(CamposFiscais::camposDeEndereco()),
            Section::make('Emissão')->icon(Heroicon::OutlinedPaperAirplane)->columns(['default' => 1, 'md' => 2])->schema([
                Select::make('ambiente')->label('Ambiente')->options(Dados::AMBIENTES)->native(false)->required(),
                TextInput::make('descricao_servico')->label('Descrição na nota de serviço')->maxLength(200)->required()
                    ->helperText('Aparece na nota. Evite nomes de procedimentos, para preservar o paciente.'),
                Select::make('canal_nfse')->label('Nota de serviço (NFS-e)')->options(Dados::CANAIS_NFSE)->live()->native(false)->required(),
                Select::make('canal_nfce')->label('Nota de produto (NFC-e)')->options(Dados::CANAIS)->native(false)->required(),
                TextInput::make('serie_nfse')->label('Série da nota de serviço')->integer()->minValue(1)->maxValue(32767)->default(1)->required()
                    ->helperText('Deixe 1. Mude só se outro sistema já usou esta série no Emissor Nacional.'),
                TextInput::make('percentual_tributos_sn')->label('Percentual de tributos do Simples')->numeric()->minValue(0)->maxValue(99)->step(0.01)->suffix('%')
                    ->helperText('Só para ME/EPP no Emissor Nacional. O contador informa.'),
                Select::make('apuracao_sn')->label('Como o Simples recolhe')->options(Dados::APURACOES_SN)->native(false)
                    ->helperText('Só para ME/EPP. Vazio: tudo pelo Simples.'),
            ]),
        ]);
    }

    public function salvar(): void
    {
        abort_unless(static::canAccess(), 403);

        $dados = $this->form->getState();
        $dados['uf'] = filled($dados['uf'] ?? null) ? mb_strtoupper($dados['uf']) : null;

        Dados::atual()->fill($dados)->save();

        Notification::make()->title('Configuração salva')->success()->send();
    }

    public function certificadoAtual(): ?Credencial
    {
        return Credencial::ativa(Credencial::CERTIFICADO);
    }

    public function cscAtual(): ?Credencial
    {
        return Credencial::ativa(Credencial::CSC);
    }

    /** null = ainda testando. */
    public function resultadoDoTeste(): ?string
    {
        return Cache::get(TestarEmissorNacional::chave(app(ContaAtual::class)->exigir()));
    }

    public function testandoConexao(): bool
    {
        return Cache::has(TestarEmissorNacional::chave(app(ContaAtual::class)->exigir()).':pedido') && $this->resultadoDoTeste() === null;
    }

    public function testarConexaoAction(): Action
    {
        return Action::make('testarConexao')->label('Testar conexão com o governo')->icon(Heroicon::OutlinedSignal)->color('gray')
            ->visible(fn () => static::canAccess() && Dados::atual()->canal_nfse === 'nacional')
            ->action(function (): void {
                $conta = app(ContaAtual::class)->exigir();
                Cache::forget(TestarEmissorNacional::chave($conta));
                Cache::put(TestarEmissorNacional::chave($conta).':pedido', true, now()->addMinutes(2));
                TestarEmissorNacional::dispatch($conta);
            });
    }

    public function certificadoAction(): Action
    {
        return Action::make('certificado')->label('Enviar certificado')->icon(Heroicon::OutlinedKey)
            ->visible(fn () => static::canAccess())
            ->modalDescription('O certificado fica guardado cifrado. Ninguém consegue baixá-lo de volta.')
            ->modalSubmitActionLabel('Guardar certificado')
            ->schema([
                FileUpload::make('arquivo')->label('Certificado A1 (.pfx)')->required()->storeFiles(false)->maxSize(100),
                TextInput::make('senha')->label('Senha do certificado')->password()->required()->maxLength(100),
            ])
            ->action(function (array $data): void {
                /** @var TemporaryUploadedFile $arquivo */
                $arquivo = $data['arquivo'];

                try {
                    $conteudo = (string) $arquivo->get();
                    $lido = Certificado::ler($conteudo, $data['senha']);
                    self::conferirCnpj($lido['cnpj']);

                    Cofre::guardar(
                        Credencial::CERTIFICADO, json_encode(['pfx' => base64_encode($conteudo), 'senha' => $data['senha']]),
                        auth()->user(), $lido['titular'], $lido['validade'],
                    );
                } catch (NotaInvalida|SegredoIndisponivel $e) {
                    // A janela fecha: o arquivo já foi apagado, então é escolher de novo.
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return;
                } finally {
                    $arquivo->delete(); // o certificado não fica solto no disco
                }

                Notification::make()->title('Certificado guardado')->success()->send();
            });
    }

    /** Certificado de outra empresa só daria erro na hora da nota. Filial e matriz (mesma base) valem. */
    private static function conferirCnpj(?string $doCertificado): void
    {
        $daClinica = strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', (string) Dados::atual()->cnpj));

        if ($doCertificado && $daClinica && substr($doCertificado, 0, 8) !== substr($daClinica, 0, 8)) {
            throw new NotaInvalida('Este certificado é de outro CNPJ. Envie o da clínica.');
        }
    }

    public function cscAction(): Action
    {
        return Action::make('csc')->label('Informar CSC')->icon(Heroicon::OutlinedQrCode)->color('gray')
            ->visible(fn () => static::canAccess())
            ->modalDescription('O código de segurança da NFC-e, gerado no site da SEFAZ.')
            ->modalSubmitActionLabel('Guardar CSC')
            ->schema([
                TextInput::make('id')->label('Identificador (ID do CSC)')->required()->maxLength(10),
                TextInput::make('csc')->label('CSC')->password()->required()->maxLength(100),
            ])
            ->action(function (array $data, Action $action): void {
                try {
                    Cofre::guardar(Credencial::CSC, json_encode(['id' => $data['id'], 'csc' => $data['csc']]), auth()->user(), 'ID '.$data['id']);
                } catch (SegredoIndisponivel $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                    $action->halt();
                }

                Notification::make()->title('CSC guardado')->success()->send();
            });
    }
}
