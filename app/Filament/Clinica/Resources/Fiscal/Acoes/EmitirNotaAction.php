<?php

namespace App\Filament\Clinica\Resources\Fiscal\Acoes;

use App\Domain\Financeiro\Models\Venda;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Domain\Fiscal\Models\ConfiguracaoFiscal;
use App\Domain\Fiscal\MontaNota;
use App\Domain\Fiscal\NotaFluxo;
use App\Domain\Fiscal\PendenciasFiscais;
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
                    foreach (MontaNota::aEmitir($record) as $pedido) {
                        if (in_array($pedido['tipo'], self::prontas($record), true)) {
                            NotaFluxo::emitir($record, $pedido['tipo'], $data['descricao'] ?? '', auth()->user(), $pedido['grupo']);
                        }
                    }
                }, 'Nota enviada para emissão');
            });
    }

    /** @return list<TipoNota> tipos com algum item ainda sem nota viva (ou com nota rejeitada) */
    private static function aEmitir(Venda $venda): array
    {
        return array_values(array_unique(array_column(MontaNota::aEmitir($venda), 'tipo'), SORT_REGULAR));
    }

    /** @return list<TipoNota> */
    private static function prontas(Venda $venda): array
    {
        return array_values(array_filter(self::aEmitir($venda), fn (TipoNota $t) => self::faltas($venda, $t) === []));
    }

    /** Só o que ainda vai ser emitido: nota já feita não trava as outras. */
    private static function faltas(Venda $venda, TipoNota $tipo): array
    {
        $ids = collect(MontaNota::aEmitir($venda))->where('tipo', $tipo)->pluck('ids')->flatten()->all();

        return PendenciasFiscais::da($venda, $tipo, $ids);
    }

    private static function linhas(Venda $venda): array
    {
        $admin = PermissoesFinanceiro::administra(auth()->user());

        $pedidos = collect(MontaNota::aEmitir($venda));

        return array_map(fn (TipoNota $tipo) => [
            'nome' => $tipo->getLabel().(($quantas = $pedidos->where('tipo', $tipo)->count()) > 1 ? " · {$quantas} notas, uma por código de serviço" : ''),
            'valor' => MontaNota::valores($venda, $tipo)->only($pedidos->where('tipo', $tipo)->pluck('ids')->flatten()->all())->sum(),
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
            ], self::faltas($venda, $tipo)),
        ], self::aEmitir($venda));
    }
}
