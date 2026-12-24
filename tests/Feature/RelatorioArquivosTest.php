<?php

use App\Domain\Contas\ContaAtual;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Domain\Relatorios\Exportar\ArquivoCsv;
use App\Domain\Relatorios\Exportar\ArquivoPdf;
use App\Domain\Relatorios\Exportar\ArquivoXlsx;
use App\Domain\Relatorios\Models\RelatorioBaixado;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Reader\XLSX\Reader;

require_once __DIR__.'/../RelatorioSupport.php';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-21 15:00'));
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    $this->actingAs($this->user);
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->ana = profissional($this->conta);
    $this->ana->update(['name' => 'Ana Fictícia']);
    $this->peeling = Procedimento::create(['nome' => 'Peeling', 'preco' => '100.00', 'intervalo_manutencao_meses' => 1]);
    $this->atender = fn (string $nome = 'Bia Lima', string $quando = '2026-12-10 09:00') => cobrar($this->user,
        atendido($this->ana, $quando, ['procedimento_id' => $this->peeling->id, 'paciente_id' => Paciente::create(['nome' => $nome])->id]), 123450);
    /** Todas as células do arquivo. @return list<list<Cell>> */
    $this->ler = function (string $conteudo): array {
        $arquivo = tempnam(sys_get_temp_dir(), 'teste');
        file_put_contents($arquivo, $conteudo);
        $leitor = new Reader;
        $leitor->open($arquivo);
        $linhas = [];
        foreach ($leitor->getSheetIterator() as $aba) {
            foreach ($aba->getRowIterator() as $linha) {
                $linhas[] = $linha->getCells();
            }
        }
        $leitor->close();
        unlink($arquivo);

        return $linhas;
    };
    $this->cabecalho = ['clinica' => 'Clínica Teste', 'titulo' => 'Atendimentos realizados', 'periodo' => '01/12/2026 a 31/12/2026', 'filtros' => 'Toda a equipe', 'autor' => 'Ana Fictícia', 'gerado_em' => '21/12/2026 às 12:00'];
});

it('CSV abre no Excel em português, com total', function () {
    ($this->atender)();
    ($this->atender)('Caio Reis', '2026-12-09 14:30');

    expect(ArquivoCsv::gerar(relatorio('atendimentos', $this->user)))->toBe("\xEF\xBB\xBF".implode("\n", [
        'Paciente;Data;Procedimento;Profissional;Cobrança;Valor',
        '"Bia Lima";"10/12/2026 09:00";Peeling;"Ana Fictícia";Pago;1.234,50',
        '"Caio Reis";"09/12/2026 14:30";Peeling;"Ana Fictícia";Pago;1.234,50',
        'Total;;;;;2.469,00',
    ])."\n");
});

it('barra e WhatsApp não vão para arquivo, e vazio fica vazio', function () {
    atendido($this->ana, '2026-11-10 09:00', ['procedimento_id' => $this->peeling->id]);
    $csv = ArquivoCsv::gerar(relatorio('retornos', $this->user));
    ($this->atender)();
    vender($this->user, 1000, ['condicao' => 'depois', 'primeiro_vencimento' => Carbon::parse('2027-01-05')]);

    expect($csv)->toContain('Paciente;Procedimento;"Última vez";"Retorno previsto";Situação'."\n")->not->toContain('wa.me')
        ->and(ArquivoCsv::gerar(relatorio('procedimentos', $this->user)))->toContain('Procedimento;Quantidade;"Valor médio";Valor'."\n")->toContain('Total;1;;1.234,50')
        ->and(ArquivoCsv::gerar(relatorio('devedores', $this->user)))->toContain('"A vencer";;10,00');
});

it('Excel guarda valor como número e data como data', function () {
    ($this->atender)();
    ($this->atender)();
    $linhas = ($this->ler)(ArquivoXlsx::gerar(relatorio('atendimentos', $this->user), 'Atendimentos realizados'));

    expect($linhas)->toHaveCount(4)
        ->and($linhas[0][5]->getValue())->toBe('Valor')
        ->and($linhas[1][1]->getValue())->toBeInstanceOf(DateTimeInterface::class)
        ->and($linhas[1][1]->getValue()->format('Y-m-d H:i'))->toBe('2026-12-10 09:00')
        ->and($linhas[1][5]->getValue())->toBe(1234.5)
        ->and((float) $linhas[3][5]->getValue())->toBe(2469.0);
});

it('Excel aceita relatório vazio', function () {
    expect(($this->ler)(ArquivoXlsx::gerar(relatorio('atendimentos', $this->user), 'Título: com [sinais] / e nome muito, muito comprido')))->toHaveCount(1);
});

it('texto digitado não vira fórmula', function () {
    ($this->atender)('=1+1');
    $dados = relatorio('atendimentos', $this->user);
    $arquivo = tempnam(sys_get_temp_dir(), 'teste');
    file_put_contents($arquivo, ArquivoXlsx::gerar($dados, 'T'));
    $zip = new ZipArchive;
    $zip->open($arquivo);
    $aba = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    unlink($arquivo);

    // Sem largura, a data com hora apareceria como ####.
    expect($aba)->toContain('<col min="2" max="2" width="18"');
    expect(ArquivoCsv::gerar($dados))->toContain("'=1+1;")->and($aba)->not->toContain('<f>')
        ->and(($this->ler)(ArquivoXlsx::gerar($dados, 'T'))[1][0]->getValue())->toBe('=1+1');
});

it('PDF leva cabeçalho, linhas, total e o aviso, com o texto escapado', function () {
    Http::fake(['*' => Http::response('%PDF-')]);
    ($this->atender)('Bia <b>Lima</b>');

    expect(ArquivoPdf::gerar(relatorio('atendimentos', $this->user), $this->cabecalho))->toBe('%PDF-');
    Http::assertSent(function ($pedido) {
        $html = $pedido->body();
        foreach (['Clínica Teste', 'Atendimentos realizados', '01/12/2026 a 31/12/2026', 'Toda a equipe', '10/12/2026 09:00', 'R$ 1.234,50', 'Total', 'Gerado em 21/12/2026 às 12:00 por Ana Fictícia',
            'Documento com dados pessoais. Guarde com cuidado.', 'Bia &lt;b&gt;Lima&lt;/b&gt;'] as $trecho) {
            expect($html)->toContain($trecho);
        }

        return true;
    });
});

it('PDF avisa quando o conversor falha', function (Closure $falha) {
    Http::fake(['*' => $falha]);

    expect(fn () => ArquivoPdf::gerar(relatorio('atendimentos', $this->user), $this->cabecalho))->toThrow(RuntimeException::class);
})->with([
    'erro' => [fn () => Http::response('', 500)],
    'fora do ar' => [fn () => throw new ConnectionException('fora do ar')],
]);

it('iniciais valem nos três formatos', function () {
    Http::fake(['*' => Http::response('%PDF-')]);
    ($this->atender)();
    $dados = relatorio('atendimentos', $this->user)->comIniciais();
    ArquivoPdf::gerar($dados, $this->cabecalho);

    expect(ArquivoCsv::gerar($dados))->toContain('"B. L."')->not->toContain('Bia')
        ->and(($this->ler)(ArquivoXlsx::gerar($dados, 'T'))[1][0]->getValue())->toBe('B. L.');
    Http::assertSent(fn ($pedido) => str_contains($pedido->body(), 'B. L.') && ! str_contains($pedido->body(), 'Bia'));
});

it('o registro de quem baixou é de cada clínica', function () {
    $campos = ['relatorio' => 'atendimentos', 'formato' => 'csv', 'de' => '2026-12-01', 'ate' => '2026-12-31', 'linhas' => 3, 'so_iniciais' => true];
    RelatorioBaixado::create($campos + ['user_id' => $this->user->id]);

    expect(RelatorioBaixado::sole())->so_iniciais->toBeTrue()->conta_id->toBe($this->conta->id)
        ->and(comoConta(criarConta('Outra'), fn () => RelatorioBaixado::count()))->toBe(0);
});
