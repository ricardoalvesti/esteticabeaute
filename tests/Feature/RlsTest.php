<?php

use App\Domain\Cofre\Cofre;
use App\Domain\Cofre\Models\Credencial;
use App\Domain\Contas\ContaAtual;
use App\Domain\Financeiro\PacoteFluxo;
use App\Domain\Fiscal\NotaFluxo;
use App\Domain\Fiscal\TipoNota;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Portal\Models\PortalAcesso;
use App\Domain\Suplementacao\Models\Sintoma;
use App\Domain\Suplementacao\Models\Suplemento;
use App\Support\Fuso;
use App\Support\Rls;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../CofreSupport.php';
require_once __DIR__.'/../FiscalSupport.php';
require_once __DIR__.'/../EstoqueSupport.php';
require_once __DIR__.'/../ComissaoSupport.php';
require_once __DIR__.'/../DespesaSupport.php';
require_once __DIR__.'/../FinanceiroSupport.php';

/**
 * Os testes rodam com o dono do banco (ignora o RLS). Aqui assumimos o papel da aplicação, `es_app`, que obedece.
 */
function comoPapelDaAplicacao(callable $fn): mixed
{
    DB::unprepared(<<<'SQL'
        do $$ begin
            if not exists (select 1 from pg_roles where rolname = 'es_app') then
                create role es_app login nosuperuser nobypassrls password 'es_app';
            end if;
        end $$;
        grant usage on schema public to es_app;
        grant select, insert, update, delete on all tables in schema public to es_app;
        grant usage, select on all sequences in schema public to es_app;
    SQL);
    DB::statement('set role es_app');
    Rls::limpar();

    try {
        return $fn();
    } finally {
        DB::statement('reset role');
        Rls::limpar();
    }
}

beforeEach(function () {
    $this->a = criarConta('Clínica A');
    $this->b = criarConta('Clínica B');
    $this->pa = comoConta($this->a, fn () => Paciente::create(['nome' => 'Paciente A']));
    $this->pb = comoConta($this->b, fn () => Paciente::create(['nome' => 'Paciente B']));
    app(ContaAtual::class)->limpar();
});

it('sem clínica definida o banco não devolve nada', function () {
    $total = comoPapelDaAplicacao(fn () => DB::table('pacientes')->count());

    expect($total)->toBe(0);
});

it('com a clínica A o banco só devolve linhas da A, mesmo sem o escopo da aplicação', function () {
    $nomes = comoPapelDaAplicacao(function () {
        app(ContaAtual::class)->definirId($this->a->id);

        return [DB::table('pacientes')->pluck('nome')->all(), Paciente::withoutGlobalScopes()->pluck('nome')->all()];
    });

    expect($nomes[0])->toBe(['Paciente A'])->and($nomes[1])->toBe(['Paciente A']);
});

it('o banco recusa gravar linha de outra clínica', function () {
    $erro = comoPapelDaAplicacao(function () {
        app(ContaAtual::class)->definirId($this->a->id);

        try {
            // Savepoint: a transação do teste segue utilizável depois do erro.
            DB::transaction(fn () => DB::table('pacientes')->insert(['conta_id' => $this->b->id, 'nome' => 'Intruso', 'created_at' => now(), 'updated_at' => now()]));
        } catch (QueryException $e) {
            return $e->getMessage();
        }

        return null;
    });

    expect($erro)->toContain('row-level security')
        ->and(DB::table('pacientes')->where('nome', 'Intruso')->count())->toBe(0);
});

it('o banco ignora update e delete em linhas de outra clínica', function () {
    [$atualizadas, $apagadas] = comoPapelDaAplicacao(function () {
        app(ContaAtual::class)->definirId($this->a->id);

        return [
            DB::table('pacientes')->where('id', $this->pb->id)->update(['nome' => 'Hackeado']),
            DB::table('pacientes')->where('id', $this->pb->id)->delete(),
        ];
    });

    expect($atualizadas)->toBe(0)->and($apagadas)->toBe(0)
        ->and(DB::table('pacientes')->where('id', $this->pb->id)->value('nome'))->toBe('Paciente B');
});

it('trocar de clínica troca o que o banco mostra e limpar volta a esconder tudo', function () {
    $r = comoPapelDaAplicacao(function () {
        $atual = app(ContaAtual::class);
        $atual->definirId($this->a->id);
        $viuA = DB::table('pacientes')->pluck('nome')->all();
        $atual->definirId($this->b->id);
        $viuB = DB::table('pacientes')->pluck('nome')->all();
        $atual->limpar();

        return [$viuA, $viuB, DB::table('pacientes')->count()];
    });

    expect($r)->toBe([['Paciente A'], ['Paciente B'], 0]);
});

it('o isolamento explícito enxerga todas as clínicas e depois volta ao normal', function () {
    $r = comoPapelDaAplicacao(function () {
        app(ContaAtual::class)->definirId($this->a->id);

        return [Rls::semIsolamento(fn () => DB::table('pacientes')->count()), DB::table('pacientes')->count()];
    });

    expect($r)->toBe([2, 1]);
});

it('o isolamento explícito é desfeito mesmo se der erro', function () {
    $depois = comoPapelDaAplicacao(function () {
        app(ContaAtual::class)->definirId($this->a->id);

        try {
            Rls::semIsolamento(fn () => throw new RuntimeException('falhou'));
        } catch (RuntimeException) {
        }

        return DB::table('pacientes')->count();
    });

    expect($depois)->toBe(1);
});

it('tabelas filhas só aparecem para a clínica dona do pai', function () {
    comoConta($this->b, function () {
        $s = Suplemento::create(['nome' => 'Vitamina B']);
        $sint = Sintoma::create(['nome' => 'Sintoma B']);
        DB::table('sintoma_suplemento')->insert(['sintoma_id' => $sint->id, 'suplemento_id' => $s->id]);
    });
    app(ContaAtual::class)->limpar();

    [$naA, $naB] = comoPapelDaAplicacao(function () {
        $atual = app(ContaAtual::class);
        $atual->definirId($this->a->id);
        $a = DB::table('sintoma_suplemento')->count();
        $atual->definirId($this->b->id);

        return [$a, DB::table('sintoma_suplemento')->count()];
    });

    expect($naA)->toBe(0)->and($naB)->toBe(1);
});

it('o link do portal é achado sem clínica definida, mas os dados do paciente continuam fechados', function () {
    ['token' => $token] = comoConta($this->a, fn () => PortalAcesso::emitir($this->pa));
    app(ContaAtual::class)->limpar();

    [$acesso, $pacienteSemClinica, $valido] = comoPapelDaAplicacao(function () use ($token) {
        $acesso = PortalAcesso::porToken($token);

        return [$acesso?->conta_id, Paciente::find($this->pa->id), $acesso?->valido()];
    });

    expect($acesso)->toBe($this->a->id)->and($pacienteSemClinica)->toBeNull()->and($valido)->toBeFalse();
});

it('o papel da aplicação não ignora o RLS, e o dono sim', function () {
    expect(Rls::conexaoIgnoraRls())->toBeTrue()
        ->and(comoPapelDaAplicacao(fn () => Rls::conexaoIgnoraRls()))->toBeFalse();
});

it('toda tabela com conta_id (exceto users) tem RLS ligado', function () {
    expect(Rls::tabelasDescobertas())->toBe([]);
});

it('vendas, itens, parcelas e recebimentos de outra clínica não aparecem, nem sem o escopo da aplicação', function () {
    $tabelas = ['vendas', 'venda_itens', 'parcelas', 'recebimentos'];
    comoConta($this->b, fn () => vender(criarUsuario($this->b)));

    $contar = fn ($conta) => comoPapelDaAplicacao(function () use ($conta, $tabelas) {
        app(ContaAtual::class)->definirId($conta->id);

        return array_map(fn ($t) => DB::table($t)->count(), $tabelas);
    });

    expect($contar($this->a))->toBe([0, 0, 0, 0])->and($contar($this->b))->toBe([1, 1, 1, 1]);
});

it('o papel da aplicação consegue vender e receber', function () {
    $user = criarUsuario($this->a);

    $quitada = comoPapelDaAplicacao(fn () => comoConta($this->a, fn () => vender($user)->quitada()));

    expect($quitada)->toBeTrue();
});

it('pacotes, saldos e sessões de outra clínica não aparecem, nem sem o escopo da aplicação', function () {
    $tabelas = ['pacotes', 'pacote_itens', 'pacientes_pacotes', 'sessoes_consumidas'];
    $b = criarUsuario($this->b);

    // Vende e dá baixa já com o papel da aplicação: prova também as permissões de gravação.
    comoPapelDaAplicacao(fn () => comoConta($this->b, fn () => PacoteFluxo::darBaixa(pacoteVendido($b), Fuso::hoje(), $b)));

    $contar = fn ($conta) => comoPapelDaAplicacao(function () use ($conta, $tabelas) {
        app(ContaAtual::class)->definirId($conta->id);

        return array_map(fn ($t) => DB::table($t)->count(), $tabelas);
    });

    expect($contar($this->a))->toBe([0, 0, 0, 0])->and($contar($this->b))->toBe([1, 1, 1, 1]);
});

it('comissões de outra clínica não aparecem, nem sem o escopo da aplicação', function () {
    $b = criarUsuario($this->b);
    $prof = profissional($this->b);
    comoPapelDaAplicacao(fn () => comoConta($this->b, function () use ($b, $prof) {
        regra();
        venderCom($b, $prof);
        fechar($b, $prof);
    }));

    $contar = fn ($conta) => comoPapelDaAplicacao(function () use ($conta) {
        app(ContaAtual::class)->definirId($conta->id);

        return array_map(fn ($t) => DB::table($t)->count(), ['regras_comissao', 'fechamentos_comissao', 'comissoes']);
    });

    expect($contar($this->a))->toBe([0, 0, 0])->and($contar($this->b))->toBe([1, 1, 1]);
});

it('despesas de outra clínica não aparecem, nem sem o escopo da aplicação', function () {
    $b = criarUsuario($this->b);
    comoPapelDaAplicacao(fn () => comoConta($this->b, fn () => lancar($b)));

    $contar = fn ($conta) => comoPapelDaAplicacao(function () use ($conta) {
        app(ContaAtual::class)->definirId($conta->id);

        return [DB::table('despesas')->count(), DB::table('categorias_despesa')->count()];
    });

    expect($contar($this->a))->toBe([0, 10])->and($contar($this->b))->toBe([1, 10]);
});

it('compras e estoque de outra clínica não aparecem, nem sem o escopo da aplicação', function () {
    $tabelas = ['fornecedores', 'compras', 'compra_itens', 'estoque_lotes', 'estoque_movimentos'];
    $b = criarUsuario($this->b);

    comoPapelDaAplicacao(fn () => comoConta($this->b, function () use ($b) {
        ligarEstoque();
        comprar($b, produtoControlado());
    }));

    $contar = fn ($conta) => comoPapelDaAplicacao(function () use ($conta, $tabelas) {
        app(ContaAtual::class)->definirId($conta->id);

        return array_map(fn ($t) => DB::table($t)->count(), $tabelas);
    });

    expect($contar($this->a))->toBe([0, 0, 0, 0, 0])->and($contar($this->b))->toBe([1, 1, 1, 1, 1]);
});

it('cofre, configuração e notas de outra clínica não aparecem', function () {
    Storage::fake('docs');
    cofreDeTeste();
    $b = criarUsuario($this->b);
    comoPapelDaAplicacao(fn () => comoConta($this->b, function () use ($b) {
        configurarFiscal();
        Cofre::guardar(Credencial::CSC, 'x', $b);
        NotaFluxo::emitir(venderMisto($b), TipoNota::Nfse, '', $b);
    }));

    $contar = fn ($conta) => comoPapelDaAplicacao(function () use ($conta) {
        app(ContaAtual::class)->definirId($conta->id);

        return array_map(fn ($t) => DB::table($t)->count(), ['cofre_chaves', 'credenciais_fiscais', 'configuracoes_fiscais', 'series_fiscais', 'notas_fiscais', 'nota_eventos']);
    });

    expect($contar($this->a))->toBe([0, 0, 0, 0, 0, 0])->and(min($contar($this->b)))->toBeGreaterThan(0);
});
