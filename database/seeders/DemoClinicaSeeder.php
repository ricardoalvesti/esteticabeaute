<?php

namespace Database\Seeders;

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use App\Domain\Contas\StatusConta;
use App\Domain\Estoque\CompraFluxo;
use App\Domain\Estoque\Models\Fornecedor;
use App\Domain\Fichas\ModelosPadrao;
use App\Domain\Financeiro\ComissaoFluxo;
use App\Domain\Financeiro\DespesaFluxo;
use App\Domain\Financeiro\Models\CategoriaDespesa;
use App\Domain\Financeiro\Models\FormaPagamento;
use App\Domain\Financeiro\Models\Pacote;
use App\Domain\Financeiro\Models\RegraComissao;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Financeiro\VendaFluxo;
use App\Domain\Fiscal\Models\ConfiguracaoFiscal;
use App\Domain\Fiscal\NotaFluxo;
use App\Domain\Fiscal\PendenciasFiscais;
use App\Domain\Fiscal\TipoNota;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Planos\Models\Plano;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Domain\Produtos\Models\Produto;
use App\Models\User;
use App\Support\Fuso;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Clínica fictícia para conhecer o sistema. Pacientes e dados inventados; nada aqui é clínico real. */
class DemoClinicaSeeder extends Seeder
{
    public function run(): void
    {
        $conta = Conta::firstOrCreate(
            ['nome' => 'Clínica Aurora (demonstração)'],
            [
                'email' => 'contato@aurora.demo',
                'plano_id' => Plano::where('nome', 'Profissional')->value('id'),
                'status' => StatusConta::Ativa,
                'contratada_em' => now(),
            ],
        );

        $admin = User::firstOrCreate(
            ['email' => 'admin@aurora.demo'],
            ['conta_id' => $conta->id, 'name' => 'Dra. Helena Duarte', 'papel' => PapelUsuario::Admin, 'password' => 'demo-es-2026', 'ativo' => true],
        );

        User::firstOrCreate(
            ['email' => 'recepcao@aurora.demo'],
            ['conta_id' => $conta->id, 'name' => 'Camila Rocha', 'papel' => PapelUsuario::Recepcao, 'password' => 'demo-es-2026', 'ativo' => true],
        );

        app(ContaAtual::class)->comoConta($conta, function () use ($admin, $conta) {
            if (Paciente::query()->exists()) {
                return;
            }

            // Intervalos de manutenção ilustrativos; a clínica define os seus.
            $toxina = Procedimento::create(['nome' => 'Toxina botulínica', 'preco' => '900.00', 'custo' => '350.00', 'duracao_minutos' => 45, 'intervalo_manutencao_meses' => 4]);
            $limpeza = Procedimento::create(['nome' => 'Limpeza de pele', 'preco' => '180.00', 'custo' => '40.00', 'duracao_minutos' => 60, 'intervalo_manutencao_meses' => 1]);
            $avaliacao = Procedimento::create(['nome' => 'Avaliação inicial', 'preco' => '120.00', 'duracao_minutos' => 30]);
            Procedimento::create(['nome' => 'Ácido hialurônico', 'duracao_minutos' => 60, 'intervalo_manutencao_meses' => 12]);
            Procedimento::create(['nome' => 'Bioestimulador', 'duracao_minutos' => 60, 'intervalo_manutencao_meses' => 12]);
            // Liga cada procedimento ao seu modelo de ficha.
            ModelosPadrao::criarPara($conta);

            $pacientes = [
                ['nome' => 'Marina Alves', 'telefone' => '(85) 98811-2233', 'data_nascimento' => '1988-04-12'],
                ['nome' => 'Beatriz Nogueira', 'telefone' => '(85) 98122-4455', 'data_nascimento' => '1992-09-30', 'alergias' => 'Látex'],
                ['nome' => 'Carla Mendes', 'telefone' => '(85) 99733-6677', 'data_nascimento' => '1979-01-22'],
                ['nome' => 'Fernanda Lopes', 'telefone' => '(85) 98544-8899', 'data_nascimento' => '1995-06-05'],
                ['nome' => 'Juliana Pires', 'telefone' => '(85) 99655-0011', 'data_nascimento' => '1984-11-17', 'medicamentos' => 'Anticoncepcional'],
            ];

            foreach ($pacientes as $dados) {
                Paciente::create($dados + ['aceite_lgpd_em' => now()]);
            }

            $p = Paciente::query()->orderBy('id')->get();

            // Hoje e próximos dias (agendados).
            Atendimento::create(['paciente_id' => $p[0]->id, 'procedimento_id' => $limpeza->id, 'profissional_id' => $admin->id, 'data_hora' => Fuso::hoje()->setTime(14, 0)]);
            Atendimento::create(['paciente_id' => $p[1]->id, 'procedimento_id' => $toxina->id, 'profissional_id' => $admin->id, 'data_hora' => Fuso::hoje()->setTime(16, 30)]);
            Atendimento::create(['paciente_id' => $p[2]->id, 'procedimento_id' => $avaliacao->id, 'profissional_id' => $admin->id, 'data_hora' => Fuso::hoje()->addDay()->setTime(9, 0)]);

            // Já realizados, com retorno previsto (um atrasado, outro chegando).
            Atendimento::create(['paciente_id' => $p[3]->id, 'procedimento_id' => $toxina->id, 'profissional_id' => $admin->id, 'data_hora' => Fuso::hoje()->subMonths(4)->subDays(10)->setTime(10, 0), 'status' => StatusAtendimento::Realizado]);
            Atendimento::create(['paciente_id' => $p[4]->id, 'procedimento_id' => $limpeza->id, 'profissional_id' => $admin->id, 'data_hora' => Fuso::hoje()->subDays(20)->setTime(15, 0), 'status' => StatusAtendimento::Realizado]);

            // Uma venda paga, uma com sinal e uma atrasada.
            $pix = FormaPagamento::where('nome', 'Pix')->value('id');
            $vender = fn (Paciente $paciente, Procedimento $proc, int $preco, array $dados) => VendaFluxo::registrar($dados + [
                'chave' => (string) Str::uuid(),
                'paciente_id' => $paciente->id,
                'itens' => [['tipo' => 'procedimento', 'id' => $proc->id, 'quantidade' => 1, 'preco' => $preco, 'profissional_id' => $admin->id]],
                'forma_pagamento_id' => $pix,
            ], $admin);

            // Comissão: 10% sobre o que o paciente paga, gravada em cada venda.
            RegraComissao::create(['forma' => 'percentual', 'valor' => '10.00']);

            $vender($p[4], $limpeza, 18000, ['condicao' => 'agora', 'data' => Fuso::hoje()->subDays(20)]);
            $vender($p[3], $toxina, 90000, ['condicao' => 'sinal', 'sinal' => 30000, 'vezes' => 2]);
            $vender($p[2], $avaliacao, 12000, ['condicao' => 'depois', 'data' => Fuso::hoje()->subDays(40), 'primeiro_vencimento' => Fuso::hoje()->subDays(10)]);

            // Um pacote de 10 limpezas com duas já usadas.
            $pacote = Pacote::create(['nome' => 'Limpeza de pele 10x', 'preco' => '1500.00', 'validade_meses' => 12]);
            $pacote->itens()->create(['procedimento_id' => $limpeza->id, 'sessoes' => 10]);
            $vender($p[1], $limpeza, 0, [
                'itens' => [['tipo' => 'pacote', 'id' => $pacote->id, 'quantidade' => 1, 'preco' => 150000]],
                'condicao' => 'sinal', 'sinal' => 50000, 'vezes' => 2, 'data' => Fuso::hoje()->subDays(21), 'primeiro_vencimento' => Fuso::hoje()->addDays(9),
            ]);

            foreach ([14, 7] as $dias) {
                Atendimento::create(['paciente_id' => $p[1]->id, 'procedimento_id' => $limpeza->id, 'profissional_id' => $admin->id, 'data_hora' => Fuso::hoje()->subDays($dias)->setTime(11, 0), 'status' => StatusAtendimento::Realizado]);
            }

            // Estoque ligado: dois frascos comprados e um mapa que usou 40 U.
            $conta->update(['controla_estoque' => true]);
            $frasco = Produto::create(['descricao' => 'Toxina exemplo 100 U', 'unidade' => 'U', 'conteudo' => '100.00', 'estoque_minimo' => '100.00', 'controla_estoque_desde' => Fuso::hoje()->subDays(30)->toDateString()]);
            CompraFluxo::registrar([
                'chave' => (string) Str::uuid(),
                'fornecedor_id' => Fornecedor::create(['nome' => 'Distribuidora Fictícia', 'telefone' => '(85) 3000-0000'])->id,
                'data' => Fuso::hoje()->subDays(20),
                'nota_numero' => '1001',
                'pagamento' => ['pago' => false, 'vezes' => 2, 'primeiro_vencimento' => Fuso::hoje()->addDays(5), 'forma_id' => null],
                'itens' => [['produto_id' => $frasco->id, 'quantidade' => 2, 'custo' => 80000, 'lote' => 'EX2026', 'validade' => Fuso::hoje()->addDays(45)]],
            ], $admin);
            MapaAplicacao::create([
                'paciente_id' => $p[1]->id, 'profissional_id' => $admin->id, 'aplicada_em' => Fuso::hoje()->subDays(7), 'produto' => $frasco->descricao, 'lote' => 'EX2026',
                'pontos' => [['id' => '1', 'x' => 90, 'y' => 60, 'r' => 1, 'u' => 20], ['id' => '2', 'x' => 110, 'y' => 60, 'r' => 1, 'u' => 20]],
            ]);

            // Contas a pagar: aluguel dos últimos meses (o primeiro já pago) e a internet vencida.
            foreach ([['Aluguel', 'Aluguel da sala', 250000, -20, 3, true], ['Internet e telefone', 'Internet', 9990, -3, 1, false]] as [$categoria, $descricao, $valor, $dias, $vezes, $pago]) {
                DespesaFluxo::lancar([
                    'chave' => (string) Str::uuid(),
                    'categoria_id' => CategoriaDespesa::where('nome', $categoria)->sole()->id,
                    'descricao' => $descricao,
                    'valor' => $valor,
                    'vencimento' => Fuso::hoje()->addDays($dias),
                    'vezes' => $vezes,
                    'pago' => $pago ? ['em' => Fuso::hoje()->addDays($dias), 'forma_id' => null] : null,
                ], $admin);
            }

            ComissaoFluxo::fechar((string) Str::uuid(), $admin, Fuso::hoje(), Fuso::hoje()->addDays(10), $admin);

            // Configuração fiscal fictícia e uma nota de teste (sem valor fiscal), para ver o caminho.
            ConfiguracaoFiscal::create([
                'razao_social' => 'Clínica Demonstração Ltda', 'cnpj' => '11.222.333/0001-81', 'inscricao_municipal' => '000000', 'inscricao_estadual' => '000000',
                'regime' => 'simples', 'aliquota_iss' => '2.00', 'logradouro' => 'Rua Fictícia', 'numero' => '100', 'bairro' => 'Centro',
                'municipio' => 'Fortaleza', 'uf' => 'CE', 'codigo_ibge' => '2304400',
            ]);
            $limpeza->update(['codigo_servico' => '06.02.01']);
            $venda = Venda::ativas()->whereHas('itens', fn ($query) => $query->where('procedimento_id', $limpeza->id))->first();

            if ($venda && PendenciasFiscais::da($venda->load(['itens', 'paciente']), TipoNota::Nfse) === []) {
                NotaFluxo::emitir($venda, TipoNota::Nfse, '', $admin);
            }
        });
    }
}
