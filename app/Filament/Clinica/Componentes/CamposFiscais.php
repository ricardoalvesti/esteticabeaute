<?php

namespace App\Filament\Clinica\Componentes;

use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Support\BuscaCep;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use RuntimeException;

/** Campos fiscais dos cadastros e o endereço. Ficam recolhidos para não atrapalhar quem não emite nota. */
class CamposFiscais
{
    private const ORIGENS = [
        '0' => '0 · Nacional', '1' => '1 · Importado direto', '2' => '2 · Importado comprado no Brasil',
        '3' => '3 · Nacional, importado acima de 40%', '4' => '4 · Nacional, processo básico',
        '5' => '5 · Nacional, importado até 40%', '6' => '6 · Importado direto, sem similar',
        '7' => '7 · Importado no Brasil, sem similar', '8' => '8 · Nacional, importado acima de 70%',
    ];

    /** Procedimentos e exames (nota de serviço). */
    public static function servico(): Section
    {
        return self::secao([
            TextInput::make('codigo_servico')->label('Código de serviço')->maxLength(20)->placeholder('Ex.: 06.02.01'),
            TextInput::make('nbs')->label('NBS')->maxLength(12),
            TextInput::make('aliquota_iss')->label('Alíquota de ISS')->numeric()->minValue(0)->maxValue(5)->step(0.01)->suffix('%')
                ->helperText('Vazio usa a da configuração fiscal.'),
            TextInput::make('ind_operacao')->label('Indicador da operação (IBS/CBS)')->regex('/^\d{6}$/')->maxLength(6)->placeholder('Ex.: 030101')
                ->validationMessages(['regex' => 'O indicador tem 6 números.']),
        ]);
    }

    /** Produtos (nota de consumidor). */
    public static function produto(): Section
    {
        return self::secao([
            TextInput::make('ncm')->label('NCM')->regex('/^\d{8}$/')->maxLength(8)->validationMessages(['regex' => 'O NCM tem 8 números.']),
            TextInput::make('cfop')->label('CFOP')->regex('/^\d{4}$/')->maxLength(4)->validationMessages(['regex' => 'O CFOP tem 4 números.'])->placeholder('Ex.: 5102'),
            TextInput::make('csosn')->label('CSOSN ou CST')->regex('/^\d{2,4}$/')->maxLength(4),
            Select::make('origem')->label('Origem')->options(self::ORIGENS)->native(false),
        ]);
    }

    public static function endereco(): Section
    {
        return Section::make('Endereço')->description('Usado na nota fiscal. Opcional.')->collapsed()->columnSpanFull()
            ->visible(fn () => PermissoesFinanceiro::vende(auth()->user()))
            ->columns(['default' => 1, 'md' => 2])->schema(self::camposDeEndereco());
    }

    /** @return list<TextInput> */
    public static function camposDeEndereco(): array
    {
        return [
            TextInput::make('cep')->label('CEP')->mask('99999-999')->maxLength(9)->extraInputAttributes(['inputmode' => 'numeric'])
                ->helperText('Digite o CEP e o endereço se preenche.')
                ->live(debounce: 500)->afterStateUpdated(self::preencherPeloCep(...)),
            TextInput::make('logradouro')->label('Rua')->maxLength(150),
            TextInput::make('numero')->label('Número')->maxLength(20),
            TextInput::make('complemento')->label('Complemento')->maxLength(60),
            TextInput::make('bairro')->label('Bairro')->maxLength(80),
            TextInput::make('municipio')->label('Cidade')->maxLength(80),
            TextInput::make('uf')->label('UF')->regex('/^[A-Za-z]{2}$/')->maxLength(2),
            TextInput::make('codigo_ibge')->label('Código IBGE da cidade')->regex('/^\d{7}$/')->maxLength(7)
                ->validationMessages(['regex' => 'O código IBGE tem 7 números.']),
        ];
    }

    private static function preencherPeloCep(?string $state, Get $get, Set $set): void
    {
        if (strlen((string) preg_replace('/\D/', '', (string) $state)) !== 8) {
            return;
        }

        try {
            $endereco = BuscaCep::buscar($state);
        } catch (RuntimeException) {
            Notification::make()->title('Não foi possível buscar o CEP agora')->body('Preencha o endereço à mão.')->warning()->send();

            return;
        }

        if ($endereco === null) {
            Notification::make()->title('CEP não encontrado')->body('Confira o número ou preencha o endereço à mão.')->warning()->send();

            return;
        }

        $mudouDeCidade = filled($get('codigo_ibge')) && $get('codigo_ibge') !== $endereco['codigo_ibge'];

        foreach ($endereco as $campo => $valor) {
            // Cidade de CEP único não traz rua nem bairro: o que foi digitado fica, salvo se era de outra cidade.
            if ($valor !== null || $mudouDeCidade) {
                $set($campo, $valor);
            }
        }
    }

    private static function secao(array $campos): Section
    {
        return Section::make('Dados fiscais')->description('Para emitir nota. O contador informa estes códigos.')
            ->collapsed()->columnSpanFull()->columns(['default' => 1, 'md' => 2])
            ->visible(fn () => PermissoesFinanceiro::administra(auth()->user()))
            ->schema([...$campos,
                TextInput::make('cst_ibs_cbs')->label('CST do IBS/CBS')->regex('/^\d{3}$/')->maxLength(3),
                TextInput::make('classificacao_ibs_cbs')->label('Classificação do IBS/CBS')->regex('/^\d{6}$/')->maxLength(6),
            ]);
    }
}
