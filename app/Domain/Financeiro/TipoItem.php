<?php

namespace App\Domain\Financeiro;

use App\Domain\Exames\Models\Exame;
use App\Domain\Financeiro\Models\Pacote;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Domain\Produtos\Models\Produto;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Database\Eloquent\Model;

/** O que se cobra do paciente, e em qual cadastro está. */
enum TipoItem: string implements HasLabel
{
    case Procedimento = 'procedimento';
    case Exame = 'exame';
    case Produto = 'produto';
    case Pacote = 'pacote';

    public function getLabel(): string
    {
        return match ($this) {
            self::Procedimento => 'Procedimento',
            self::Exame => 'Exame',
            self::Produto => 'Produto',
            self::Pacote => 'Pacote de sessões',
        };
    }

    /** @return class-string<Model> */
    public function modelo(): string
    {
        return match ($this) {
            self::Procedimento => Procedimento::class,
            self::Exame => Exame::class,
            self::Produto => Produto::class,
            self::Pacote => Pacote::class,
        };
    }

    public function descricaoDe(Model $cadastro): string
    {
        return $cadastro instanceof Produto ? $cadastro->rotulo() : $cadastro->nome;
    }

    /** @return array<int, string> os ativos do cadastro e, se vier, o já usado no atendimento */
    public function opcoes(?int $incluir = null): array
    {
        return $this->modelo()::query()->where(fn ($query) => $query->where('ativo', true)->orWhere('id', $incluir))
            ->when($this === self::Produto, fn ($query) => $query->with('marca'))
            ->get()->mapWithKeys(fn (Model $m) => [$m->getKey() => $this->descricaoDe($m)])->sort()->all();
    }
}
