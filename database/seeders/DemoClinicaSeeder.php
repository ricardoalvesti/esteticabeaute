<?php

namespace Database\Seeders;

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use App\Domain\Contas\StatusConta;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Planos\Models\Plano;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Models\User;
use App\Support\Fuso;
use Illuminate\Database\Seeder;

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

        app(ContaAtual::class)->comoConta($conta, function () use ($admin) {
            if (Paciente::query()->exists()) {
                return;
            }

            // Intervalos de manutenção ilustrativos; a clínica define os seus.
            $toxina = Procedimento::create(['nome' => 'Toxina botulínica', 'duracao_minutos' => 45, 'intervalo_manutencao_meses' => 4]);
            $limpeza = Procedimento::create(['nome' => 'Limpeza de pele', 'duracao_minutos' => 60, 'intervalo_manutencao_meses' => 1]);
            $avaliacao = Procedimento::create(['nome' => 'Avaliação inicial', 'duracao_minutos' => 30]);
            Procedimento::create(['nome' => 'Ácido hialurônico', 'duracao_minutos' => 60, 'intervalo_manutencao_meses' => 12]);
            Procedimento::create(['nome' => 'Bioestimulador', 'duracao_minutos' => 60, 'intervalo_manutencao_meses' => 12]);
            // Liga cada procedimento ao seu modelo de ficha.
            \App\Domain\Fichas\ModelosPadrao::criarPara($conta);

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
        });
    }
}
