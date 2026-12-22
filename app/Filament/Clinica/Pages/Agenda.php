<?php

namespace App\Filament\Clinica\Pages;

use App\Domain\Atendimentos\GradeAgenda;
use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Planos\LimitesDoPlano;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Filament\Clinica\Resources\Atendimentos\AtendimentoResource;
use App\Models\User;
use App\Support\Fuso;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use UnitEnum;

/**
 * Agenda com calendário: mês à esquerda (pontinhos por dia), dia ou semana à direita, filtro por profissional
 * e criação em um toque no horário vazio. A semana e o horário de funcionamento vêm da configuração da clínica.
 */
class Agenda extends Page implements HasActions
{
    use InteractsWithActions;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Atendimento';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Agenda';

    protected static ?string $title = 'Agenda';

    protected static ?string $slug = 'agenda';

    protected string $view = 'filament.pages.agenda';

    public const PX_HORA_DIA = 64;

    public const PX_HORA_SEMANA = 52;

    #[\Livewire\Attributes\Url(as: 'modo')]
    public string $modo = 'dia';

    #[\Livewire\Attributes\Url(as: 'dia')]
    public string $data = '';

    #[\Livewire\Attributes\Url(as: 'prof')]
    public ?int $profissional = null;

    /** Mês mostrado no calendário (primeiro dia, Y-m-d). */
    public string $mes = '';

    public function mount(): void
    {
        $this->data = $this->dataValida($this->data) ?? Fuso::hoje()->toDateString();
        $this->modo = in_array($this->modo, ['dia', 'semana'], true) ? $this->modo : 'dia';
        $this->mes = Carbon::parse($this->data)->startOfMonth()->toDateString();
    }

    // ---------- navegação ----------

    public function irPara(string $data): void
    {
        $d = $this->dataValida($data);

        if ($d === null) {
            return;
        }

        $this->data = $d;
        $this->mes = Carbon::parse($d)->startOfMonth()->toDateString();
    }

    public function hoje(): void
    {
        $this->irPara(Fuso::hoje()->toDateString());
    }

    public function anterior(): void
    {
        $this->irPara(Carbon::parse($this->data)->subDays($this->modo === 'semana' ? 7 : 1)->toDateString());
    }

    public function proximo(): void
    {
        $this->irPara(Carbon::parse($this->data)->addDays($this->modo === 'semana' ? 7 : 1)->toDateString());
    }

    public function mudarMes(int $delta): void
    {
        $this->mes = Carbon::parse($this->mes)->addMonthsNoOverflow($delta)->startOfMonth()->toDateString();
    }

    public function definirModo(string $modo): void
    {
        $this->modo = in_array($modo, ['dia', 'semana'], true) ? $modo : 'dia';
    }

    public function filtrar(?int $profissionalId): void
    {
        $this->profissional = $profissionalId ?: null;
    }

    private function dataValida(string $data): ?string
    {
        try {
            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) ? Carbon::createFromFormat('Y-m-d', $data)->toDateString() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    // ---------- ações ----------

    public function marcar(int $id, string $status): void
    {
        $novo = StatusAtendimento::tryFrom($status);
        $atendimento = Atendimento::findOrFail($id);

        if ($novo === null || $atendimento->status !== StatusAtendimento::Agendado) {
            return;
        }

        $atendimento->update(['status' => $novo]);

        $aviso = Notification::make()
            ->title(match ($novo) {
                StatusAtendimento::Realizado => 'Atendimento realizado',
                StatusAtendimento::Faltou => 'Falta registrada',
                default => 'Atendimento cancelado',
            })
            ->body($novo === StatusAtendimento::Realizado && $atendimento->retorno_previsto_em ? 'Retorno previsto para '.$atendimento->retorno_previsto_em->format('d/m/Y').'.' : null)
            ->success();

        \App\Filament\Clinica\Resources\Financeiro\Acoes\CobrarNotificacao::em($aviso, $atendimento)->send();
    }

    /** Toque num horário vazio: abre o formulário já com a data e a hora. */
    public function novoNoHorario(string $data, int $hora, int $minuto = 0): void
    {
        $d = $this->dataValida($data);

        if ($d === null) {
            return;
        }

        $this->mountAction('novo', ['quando' => Carbon::parse($d)->setTime(max(0, min(23, $hora)), $minuto >= 30 ? 30 : 0)->format('Y-m-d H:i:s')]);
    }

    public function novoAction(): Action
    {
        return Action::make('novo')
            ->label('Novo atendimento')
            ->icon(Heroicon::OutlinedPlus)
            ->color('accent')
            ->modalHeading('Novo atendimento')
            ->modalSubmitActionLabel('Salvar atendimento')
            ->fillForm(fn (array $arguments) => [
                'data_hora' => $arguments['quando'] ?? Carbon::parse($this->data)->setTime(Fuso::agora()->addHour()->hour, 0)->format('Y-m-d H:i:s'),
                'profissional_id' => $this->profissional ?? auth()->id(),
            ])
            ->schema([
                Select::make('paciente_id')
                    ->label('Paciente')
                    ->options(fn () => Paciente::query()->where('ativo', true)->orderBy('nome')->limit(300)->pluck('nome', 'id'))
                    ->getSearchResultsUsing(fn (string $search) => Paciente::query()->where('ativo', true)->where('nome', 'ilike', "%{$search}%")->orderBy('nome')->limit(50)->pluck('nome', 'id'))
                    ->searchable()
                    ->required()
                    ->createOptionForm([
                        TextInput::make('nome')->label('Nome completo')->required()->maxLength(150),
                        TextInput::make('telefone')->label('WhatsApp')->tel()->mask(\App\Support\Mascaras::telefone()),
                    ])
                    ->createOptionUsing(function (array $data) {
                        $conta = auth()->user()->conta->loadMissing('plano');

                        if (LimitesDoPlano::pacientesEsgotado($conta)) {
                            Notification::make()->title('Limite de pacientes do plano atingido')->body(LimitesDoPlano::mensagemPacientes($conta))->danger()->persistent()->send();

                            throw new Halt;
                        }

                        return Paciente::create($data)->getKey();
                    }),
                Select::make('procedimento_id')->label('Procedimento')
                    ->options(fn () => Procedimento::query()->where('ativo', true)->orderBy('nome')->pluck('nome', 'id'))->searchable(),
                Select::make('profissional_id')->label('Profissional')
                    ->options(fn () => $this->profissionais())->searchable(),
                DateTimePicker::make('data_hora')->label('Data e hora')->seconds(false)->native(false)->displayFormat('d/m/Y H:i')->required(),
                Textarea::make('observacoes')->label('Observações')->rows(2),
            ])
            ->action(function (array $data): void {
                Atendimento::create($data);

                Notification::make()->title('Atendimento salvo')->success()->send();
            });
    }

    /** @return Collection<int, string> */
    public function profissionais(): Collection
    {
        return User::query()->where('conta_id', auth()->user()->conta_id)->where('ativo', true)->orderBy('name')->pluck('name', 'id');
    }

    public function urlLista(): string
    {
        return AtendimentoResource::getUrl('index');
    }

    // ---------- dados para a tela ----------

    /** Configuração da clínica: primeiro dia da semana (0 domingo, 1 segunda) e horário de funcionamento. */
    private function conta(): \App\Domain\Contas\Models\Conta
    {
        return auth()->user()->conta;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $conta = $this->conta();
        $primeiroDia = (int) $conta->agenda_inicio_semana === 1 ? 1 : 0;
        $hoje = Fuso::hoje();
        $sel = Carbon::parse($this->data);
        $mes = Carbon::parse($this->mes);

        // Calendário do mês: contagem de atendimentos por dia (sem os cancelados).
        $ini = $mes->copy()->startOfMonth();
        $fim = $mes->copy()->endOfMonth();
        $contagem = Atendimento::query()
            ->whereBetween('data_hora', [$ini->copy()->startOfDay(), $fim->copy()->endOfDay()])
            ->where('status', '!=', StatusAtendimento::Cancelado->value)
            ->when($this->profissional, fn ($q) => $q->where('profissional_id', $this->profissional))
            ->get(['data_hora'])
            ->countBy(fn ($a) => $a->data_hora->toDateString());

        $semanaCal = [];
        $cursor = $ini->copy()->subDays(($ini->dayOfWeek - $primeiroDia + 7) % 7);

        while ($cursor <= $fim) {
            $linha = [];

            for ($i = 0; $i < 7; $i++) {
                $linha[] = ['data' => $cursor->toDateString(), 'dia' => $cursor->day, 'fora' => $cursor->month !== $mes->month,
                    'hoje' => $cursor->isSameDay($hoje), 'sel' => $cursor->isSameDay($sel), 'n' => (int) ($contagem[$cursor->toDateString()] ?? 0)];
                $cursor->addDay();
            }

            $semanaCal[] = $linha;
        }

        $nomesSemana = $primeiroDia === 1 ? ['S', 'T', 'Q', 'Q', 'S', 'S', 'D'] : ['D', 'S', 'T', 'Q', 'Q', 'S', 'S'];

        // Dias exibidos na grade: o dia escolhido, ou os sete da semana (que contém o dia).
        if ($this->modo === 'semana') {
            $inicioSemana = $sel->copy()->subDays(($sel->dayOfWeek - $primeiroDia + 7) % 7);
            $dias = collect(range(0, 6))->map(fn ($i) => $inicioSemana->copy()->addDays($i));
        } else {
            $dias = collect([$sel->copy()]);
        }

        $atendimentos = Atendimento::query()
            ->with(['paciente', 'procedimento', 'profissional'])
            ->whereBetween('data_hora', [$dias->first()->copy()->startOfDay(), $dias->last()->copy()->endOfDay()])
            ->when($this->profissional, fn ($q) => $q->where('profissional_id', $this->profissional))
            ->orderBy('data_hora')
            ->get();

        $itens = $atendimentos->map(function (Atendimento $a) {
            $ini = $a->data_hora->hour * 60 + $a->data_hora->minute;

            return ['id' => $a->id, 'ini' => $ini, 'fim' => $ini + max(15, (int) ($a->procedimento?->duracao_minutos ?? 60)), 'dia' => $a->data_hora->toDateString()];
        })->all();

        [$h0, $h1] = GradeAgenda::janela((int) $conta->agenda_hora_inicio, (int) $conta->agenda_hora_fim, $itens);

        // Faixas lado a lado por dia (atendimentos sobrepostos não escondem uns aos outros).
        $faixas = [];

        foreach (collect($itens)->groupBy('dia') as $doDia) {
            $faixas += GradeAgenda::faixas($doDia->all());
        }

        $px = $this->modo === 'semana' ? self::PX_HORA_SEMANA : self::PX_HORA_DIA;
        $eventos = $atendimentos->map(function (Atendimento $a) use ($itens, $faixas, $h0, $px) {
            $item = collect($itens)->firstWhere('id', $a->id);
            $f = $faixas[$a->id] ?? ['faixa' => 0, 'faixas' => 1];

            return [
                'a' => $a,
                'dia' => $item['dia'],
                'topo' => round(($item['ini'] - $h0 * 60) / 60 * $px, 1),
                'altura' => max(round(($item['fim'] - $item['ini']) / 60 * $px - 3, 1), 28),
                'esq' => round($f['faixa'] / $f['faixas'] * 100, 2),
                'larg' => round(100 / $f['faixas'], 2),
                'classe' => match ($a->status) {
                    StatusAtendimento::Realizado => 'ok',
                    StatusAtendimento::Faltou => 'faltou',
                    StatusAtendimento::Cancelado => 'cancelado',
                    default => $a->remarcacao_pedida_em ? 'pediu' : ($a->confirmado_em ? 'confirmado' : 'agendado'),
                },
            ];
        });

        $agora = Fuso::agora();

        return [
            'primeiroDia' => $primeiroDia,
            'mesRotulo' => $mes->translatedFormat('F \d\e Y'),
            'semanaCal' => $semanaCal,
            'nomesSemana' => $nomesSemana,
            'dias' => $dias,
            'h0' => $h0,
            'h1' => $h1,
            'px' => $px,
            'eventos' => $eventos,
            'agoraTopo' => ($agora->hour >= $h0 && $agora->hour < $h1) ? round(($agora->hour * 60 + $agora->minute - $h0 * 60) / 60 * $px, 1) : null,
            'hoje' => $hoje,
            'tituloPeriodo' => $this->modo === 'semana'
                ? $dias->first()->translatedFormat('d').' a '.$dias->last()->translatedFormat('d \d\e F \d\e Y')
                : $sel->translatedFormat('l, d \d\e F'),
            'totalPeriodo' => $atendimentos->where('status', '!=', StatusAtendimento::Cancelado)->count(),
            'profissionais' => $this->profissionais(),
        ];
    }
}
