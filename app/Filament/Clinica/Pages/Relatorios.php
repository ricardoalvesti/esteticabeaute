<?php

namespace App\Filament\Clinica\Pages;

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Relatorios\Dados;
use App\Domain\Relatorios\Exportar\ArquivoCsv;
use App\Domain\Relatorios\Exportar\ArquivoPdf;
use App\Domain\Relatorios\Exportar\ArquivoXlsx;
use App\Domain\Relatorios\Filtro;
use App\Domain\Relatorios\Models\RelatorioBaixado;
use App\Domain\Relatorios\Relatorio;
use App\Models\User;
use App\Support\Fuso;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Lista de relatórios ao lado, o escolhido à direita, e o download do que está filtrado. */
class Relatorios extends Page
{
    public const PERIODOS = ['hoje' => 'Hoje', 'semana' => '7 dias', 'mes' => 'Este mês', 'anterior' => 'Mês passado', 'datas' => 'Escolher datas'];

    private const POR_PAGINA = 50;

    private const MIMES = [
        'pdf' => 'application/pdf',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv' => 'text/csv; charset=UTF-8',
    ];

    protected string $view = 'filament.pages.relatorios';

    protected static ?string $slug = 'relatorios';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static ?int $navigationSort = -5;

    protected static ?string $navigationLabel = 'Relatórios';

    protected static ?string $title = 'Relatórios';

    /** O único campo no endereço: a busca e os filtros podem ter nome de paciente. */
    #[Url]
    public string $r = '';

    public string $periodo = 'mes';

    public string $de = '';

    public string $ate = '';

    public string $profissional = '';

    public string $busca = '';

    public bool $iniciais = false;

    public int $pagina = 1;

    private ?Dados $dados = null;

    /** O título é o do relatório aberto, dentro da página. */
    public function getHeading(): string
    {
        return '';
    }

    public function updated(string $campo): void
    {
        if ($campo !== 'iniciais') {
            $this->pagina = 1;
        }

        if ($campo === 'r') {
            $this->busca = '';
        }
    }

    public function irPara(int $pagina): void
    {
        $this->pagina = $pagina;
    }

    public function baixar(string $formato): ?StreamedResponse
    {
        abort_unless(isset(self::MIMES[$formato]), 404);

        $relatorio = $this->relatorio();
        $definicao = $relatorio->definicao();
        [$de, $ate] = $this->datas();
        $dados = $this->iniciais ? $this->dados()->comIniciais() : $this->dados();

        if ($formato === 'pdf' && $dados->linhas->count() > ArquivoPdf::LIMITE) {
            Notification::make()->title('São muitas linhas para PDF. Baixe em Excel ou use um período menor.')->warning()->send();

            return null;
        }

        try {
            // Monta antes de responder: a clínica atual vale durante a requisição, não durante o envio.
            $conteudo = match ($formato) {
                'csv' => ArquivoCsv::gerar($dados),
                'xlsx' => ArquivoXlsx::gerar($dados, $definicao->titulo()),
                'pdf' => ArquivoPdf::gerar($dados, $this->cabecalho($relatorio)),
            };
        } catch (RuntimeException $e) {
            report($e);
            Notification::make()->title($formato === 'pdf' ? 'Não foi possível gerar o PDF agora. Tente novamente.' : 'Não foi possível gerar o arquivo agora. Tente novamente.')->danger()->send();

            return null;
        }

        $comPeriodo = $definicao->usaPeriodo();
        RelatorioBaixado::create([
            'user_id' => auth()->id(), 'relatorio' => $relatorio->value, 'formato' => $formato,
            'de' => $comPeriodo ? $de : null, 'ate' => $comPeriodo ? $ate : null,
            'linhas' => $dados->linhas->count(), 'so_iniciais' => $this->iniciais,
        ]);
        $dias = $comPeriodo ? $de->toDateString().'-a-'.$ate->toDateString() : Fuso::hoje()->toDateString();

        return response()->streamDownload(fn () => print $conteudo, "{$relatorio->value}-{$dias}.{$formato}", ['Content-Type' => self::MIMES[$formato]]);
    }

    /** O escolhido, se a pessoa pode ver; senão, o primeiro que ela pode. */
    private function relatorio(): Relatorio
    {
        $visiveis = Relatorio::visiveis(auth()->user());
        $escolhido = Relatorio::tryFrom($this->r);

        return in_array($escolhido, $visiveis, true) ? $escolhido : $visiveis[0];
    }

    private function dados(): Dados
    {
        [$de, $ate] = $this->datas();

        $definicao = $this->relatorio()->definicao();
        // Sem o seletor na tela, uma escolha feita em outro relatório mudaria o total sem ninguém ver.
        $profissional = $definicao->usaProfissional() && ctype_digit($this->profissional) ? (int) $this->profissional : null;

        return $this->dados ??= $definicao->dados(
            new Filtro($de, $ate, $profissional, $this->busca),
            auth()->user(),
        );
    }

    /** @return array{Carbon, Carbon, bool} início, fim e se foi preciso cortar para 12 meses */
    private function datas(): array
    {
        $hoje = Fuso::hoje();
        $mes = fn (Carbon $dia) => [$dia->copy()->startOfMonth(), $dia->copy()->endOfMonth()->startOfDay(), false];

        return match ($this->periodo) {
            'hoje' => [$hoje, $hoje->copy(), false],
            'semana' => [$hoje->copy()->subDays(6), $hoje, false],
            'anterior' => $mes($hoje->copy()->subMonthNoOverflow()),
            'datas' => $this->escolhidas($hoje),
            default => $mes($hoje),
        };
    }

    /** O que veio da tela, sem confiar no formato, na ordem nem no tamanho. */
    private function escolhidas(Carbon $hoje): array
    {
        $dia = function (string $texto): ?Carbon {
            $data = preg_match('/^\d{4}-\d{2}-\d{2}$/', $texto) ? Carbon::createFromFormat('!Y-m-d', $texto) : null;

            return $data && $data->toDateString() === $texto ? $data : null;
        };
        // Data apagada ou inválida: vale o mês da outra.
        $de = $dia($this->de) ?? ($dia($this->ate) ?? $hoje)->copy()->startOfMonth();
        $ate = $dia($this->ate) ?? $de->copy()->endOfMonth()->startOfDay();
        [$de, $ate] = $de->lte($ate) ? [$de, $ate] : [$ate, $de];
        $limite = $ate->copy()->subYearNoOverflow()->addDay();

        return $de->lt($limite) ? [$limite, $ate, true] : [$de, $ate, false];
    }

    private function textoPeriodo(): string
    {
        [$de, $ate] = $this->datas();

        return $de->isSameDay($ate) ? $de->format('d/m/Y') : $de->format('d/m/Y').' a '.$ate->format('d/m/Y');
    }

    /** @return array{clinica: string, titulo: string, periodo: string, filtros: string, autor: string, gerado_em: string} */
    private function cabecalho(Relatorio $relatorio): array
    {
        $definicao = $relatorio->definicao();
        $quem = match (true) {
            ! $definicao->usaProfissional() => null,
            ! $this->escolheProfissional() => auth()->user()->name,
            default => $this->equipe()[(int) $this->profissional] ?? 'Toda a equipe',
        };

        return [
            'clinica' => auth()->user()->conta->nome,
            'titulo' => $definicao->titulo(),
            'periodo' => $definicao->usaPeriodo() ? $this->textoPeriodo() : 'Situação em '.Fuso::hoje()->format('d/m/Y'),
            // Sem o texto buscado: pode ser o nome de um paciente em um arquivo só com iniciais.
            'filtros' => implode(' · ', array_filter([$quem, trim($this->busca) === '' ? null : 'com busca'])),
            'autor' => auth()->user()->name,
            'gerado_em' => Fuso::agora()->format('d/m/Y \à\s H:i'),
        ];
    }

    /** O profissional vê só o que é dele: não há o que escolher. */
    private function escolheProfissional(): bool
    {
        return auth()->user()->papel !== PapelUsuario::Profissional;
    }

    /** Inclui quem já saiu: o que a pessoa fez continua nos relatórios. @return Collection<int, string> */
    private function equipe(): Collection
    {
        return User::query()->where('conta_id', auth()->user()->conta_id)->orderBy('name')->pluck('name', 'id');
    }

    protected function getViewData(): array
    {
        $relatorio = $this->relatorio();
        $definicao = $relatorio->definicao();
        $dados = $this->dados();
        $paginas = max(1, (int) ceil($dados->linhas->count() / self::POR_PAGINA));
        $this->pagina = min(max(1, $this->pagina), $paginas);

        return [
            'atual' => $relatorio,
            'definicao' => $definicao,
            'grupos' => collect(Relatorio::visiveis(auth()->user()))->groupBy(fn (Relatorio $r) => $r->definicao()->assunto()),
            'dados' => $dados,
            'linhas' => $dados->linhas->forPage($this->pagina, self::POR_PAGINA),
            'totais' => $dados->totais(),
            'paginas' => $paginas,
            'textoPeriodo' => $this->textoPeriodo(),
            'cortado' => $this->datas()[2],
            'equipe' => $definicao->usaProfissional() && $this->escolheProfissional() ? $this->equipe() : null,
            'vazio' => match (true) {
                trim($this->busca) !== '' => 'Nada encontrado para esta busca.',
                $definicao->usaPeriodo() => 'Nada neste período. Tente outras datas.',
                default => 'Nada por aqui.',
            },
        ];
    }
}
