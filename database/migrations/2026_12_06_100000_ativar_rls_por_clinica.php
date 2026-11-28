<?php

use App\Support\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Row Level Security por clínica (segunda barreira, além do ContaScope da aplicação) e permissões do papel `es_app`.
 * O papel `es_app` é criado pelo comando `es:banco:preparar` (ou pelo script docker/postgres); se ainda não existir,
 * as permissões são ignoradas aqui e podem ser aplicadas depois com o mesmo comando.
 */
return new class extends Migration
{
    private array $comContaId = [
        'acompanhamentos', 'atendimentos', 'exames', 'indicacoes_suplementacao', 'lembretes', 'mapas_aplicacao',
        'pacientes', 'portal_acessos', 'procedimentos', 'protocolos', 'resultados_exame', 'sintomas',
        'solicitacoes_exame', 'suplementos',
    ];

    private array $filhas = [
        ['exame_solicitacao_exame', 'solicitacao_exame_id', 'solicitacoes_exame'],
        ['indicacao_itens', 'indicacao_suplementacao_id', 'indicacoes_suplementacao'],
        ['indicacao_sintoma', 'indicacao_suplementacao_id', 'indicacoes_suplementacao'],
        ['protocolo_etapas', 'protocolo_id', 'protocolos'],
        ['sintoma_suplemento', 'sintoma_id', 'sintomas'],
    ];

    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        foreach ($this->comContaId as $tabela) {
            Rls::proteger($tabela);
        }

        foreach ($this->filhas as [$tabela, $coluna, $pai]) {
            Rls::protegerFilha($tabela, $coluna, $pai);
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        foreach (array_merge($this->comContaId, array_column($this->filhas, 0)) as $tabela) {
            DB::unprepared("drop policy if exists isolamento_conta on \"{$tabela}\"; alter table \"{$tabela}\" disable row level security;");
        }
    }
};
