<?php

namespace App\Domain\Relatorios\Lista;

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Mensagens\Models\MensagemPronta;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Relatorios\Coluna;
use App\Domain\Relatorios\Dados;
use App\Domain\Relatorios\Definicao;
use App\Domain\Relatorios\Filtro;
use App\Domain\Relatorios\TipoColuna;
use App\Models\User;
use App\Support\Fuso;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;

class Aniversariantes implements Definicao
{
    public function titulo(): string
    {
        return 'Aniversariantes do mês';
    }

    public function descricao(): string
    {
        return 'Para dar os parabéns com um toque.';
    }

    public function assunto(): string
    {
        return 'Pacientes';
    }

    public function icone(): Heroicon
    {
        return Heroicon::OutlinedCake;
    }

    public function usaPeriodo(): bool
    {
        return false;
    }

    public function usaProfissional(): bool
    {
        return false;
    }

    public function pode(User $u): bool
    {
        return $u->papel !== PapelUsuario::Profissional;
    }

    public function dados(Filtro $f, User $u): Dados
    {
        $colunas = [
            new Coluna('paciente', 'Paciente', TipoColuna::Paciente),
            new Coluna('dia', 'Dia'),
            new Coluna('ultima', 'Última visita', TipoColuna::Data),
            new Coluna('whatsapp', '', TipoColuna::WhatsApp),
        ];

        $hoje = Fuso::hoje();
        $conta = $u->conta;
        $parabens = new MensagemPronta(['texto' => 'Olá, {paciente}! Feliz aniversário! Desejamos muita saúde e alegria. Com carinho, {clinica}.']);

        $linhas = Paciente::query()->where('ativo', true)
            ->whereRaw('extract(month from data_nascimento) = ?', [$hoje->month])
            ->withMax(['atendimentos as ultima' => fn ($query) => $query->where('status', StatusAtendimento::Realizado->value)], 'data_hora')
            ->orderByRaw('extract(day from data_nascimento)')->orderBy('nome')->orderBy('id')->get()
            ->map(fn (Paciente $p) => [
                'paciente' => $p->nome,
                'dia' => $p->data_nascimento->format('d/m'),
                'ultima' => $p->ultima ? Carbon::parse($p->ultima) : null,
                'whatsapp' => $parabens->link($p, null, $conta),
            ])->toBase();
        $linhas = Dados::buscar($linhas, $colunas, $f->busca);

        return new Dados($colunas, $linhas, [
            ['No mês', (string) $linhas->count()],
            ['Ainda este mês', (string) $linhas->where('dia', '>=', $hoje->format('d/m'))->count()],
        ], 'Só aparece quem tem a data de nascimento no cadastro.');
    }
}
