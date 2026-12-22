<?php

namespace App\Filament\Clinica\Resources\Fiscal\Acoes;

use App\Domain\Financeiro\Models\Venda;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Domain\Fiscal\Models\ConfiguracaoFiscal;
use App\Domain\Fiscal\Models\NotaFiscal;
use App\Domain\Fiscal\MontaNota;
use App\Domain\Fiscal\NotaFluxo;
use App\Domain\Fiscal\PendenciasFiscais;
use App\Domain\Fiscal\SituacaoNota;
use App\Domain\Fiscal\TipoNota;
use App\Filament\Clinica\Pages\ConfiguracaoFiscal as PaginaConfiguracao;
use App\Filament\Clinica\Resources\Exames\ExameResource;
use App\Filament\Clinica\Resources\Procedimentos\ProcedimentoResource;
use App\Filament\Clinica\Resources\Produtos\ProdutoResource;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;

/** "Emitir nota" na venda: emite as que estão prontas e mostra o que falta nas outras. */
class EmitirNotaAction
{
    public static function make(): Action
    {
        return Action::make('emitirNota')->label('Emitir nota')->icon(Heroicon::OutlinedDocumentText)
            ->authorize(fn () => PermissoesFinanceiro::vende(auth()->user()))
            ->visible(fn (Venda $record) => $record->cancelada_em === null && self::aEmitir($record) !== [])
            ->modalHeading('Emitir nota')
            ->modalContent(fn (Venda $record) => view('filament.fiscal.emitir', ['linhas' => self::linhas($record)]))
            ->modalSubmitActionLabel('Emitir')
            ->modalSubmitAction(fn (Action $action, Venda $record) => self::prontas($record) === [] ? false : $action)
            ->fillForm(fn () => ['descricao' => ConfiguracaoFiscal::atual()->descricao_servico])
            ->schema(fn (Venda $record) => in_array(TipoNota::Nfse, self::prontas($record), true)
                ? [TextInput::make('descricao')->label('Descrição na nota de serviço')->required()->maxLength(200)]
                : [])
            ->action(function (Venda $record, array $data, Action $action): void {
                Tentar::fazer($action, function () use ($record, $data) {
                    foreach (self::prontas($record) as $tipo) {
                        NotaFluxo::emitir($record, $tipo, $data['descricao'] ?? '', auth()->user());
                    }
                }, 'Nota enviada para emissão');
            });
    }

    /** @return list<TipoNota> o que a venda pede e ainda não tem nota viva (ou foi rejeitada) */
    private static function aEmitir(Venda $venda): array
    {
        $vivas = NotaFiscal::query()->where('venda_id', $venda->id)
            ->whereNotIn('situacao', [SituacaoNota::Cancelada, SituacaoNota::Rejeitada])->pluck('tipo')->all();

        return array_values(array_filter(MontaNota::tipos($venda), fn (TipoNota $t) => ! in_array($t, $vivas, true)));
    }

    /** @return list<TipoNota> */
    private static function prontas(Venda $venda): array
    {
        return array_values(array_filter(self::aEmitir($venda), fn (TipoNota $t) => PendenciasFiscais::da($venda, $t) === []));
    }

    private static function linhas(Venda $venda): array
    {
        $admin = PermissoesFinanceiro::administra(auth()->user());

        return array_map(fn (TipoNota $tipo) => [
            'nome' => $tipo->getLabel(),
            'valor' => MontaNota::valores($venda, $tipo)->sum(),
            'semCpf' => blank($venda->paciente?->cpf),
            'pendencias' => array_map(fn (array $p) => [
                'texto' => $p['texto'],
                'url' => $admin ? match ($p['onde']) {
                    'configuracao' => PaginaConfiguracao::getUrl(),
                    'procedimento' => ProcedimentoResource::getUrl('edit', ['record' => $p['id']]),
                    'exame' => ExameResource::getUrl('edit', ['record' => $p['id']]),
                    'produto' => ProdutoResource::getUrl('edit', ['record' => $p['id']]),
                    default => null,
                } : null,
            ], PendenciasFiscais::da($venda, $tipo)),
        ], self::aEmitir($venda));
    }
}
