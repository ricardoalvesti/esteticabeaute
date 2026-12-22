<?php

namespace App\Filament\Clinica\Componentes;

use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Support\Dinheiro;
use Closure;
use Filament\Forms\Components\TextInput;
use Filament\Support\RawJs;

/** Campo em reais: a pessoa digita 1.234,56 e o banco recebe 1234.56. */
class CampoDinheiro
{
    public static function make(string $nome): TextInput
    {
        return TextInput::make($nome)
            ->prefix('R$')
            ->inputMode('decimal')
            ->mask(RawJs::make("\$money(\$input, ',', '.', 2)"))
            ->maxLength(14)
            ->placeholder('0,00')
            ->rule(fn (): Closure => function (string $attribute, $value, Closure $fail): void {
                if (Dinheiro::doCampo((string) $value) < 0) {
                    $fail('O valor não pode ser negativo.');
                }
            })
            // Com vírgula já está no formato da tela: formatar de novo multiplicaria o valor.
            ->formatStateUsing(fn ($state) => match (true) {
                blank($state) => null,
                str_contains((string) $state, ',') => $state,
                default => Dinheiro::paraCampo(Dinheiro::doBanco((string) $state)),
            })
            ->dehydrateStateUsing(fn ($state) => filled($state) ? Dinheiro::paraBanco(Dinheiro::doCampo($state)) : null);
    }

    /** Preço e custo dos cadastros: todos veem o preço, só o administrador altera; o custo só ele vê. @return list<TextInput> */
    public static function precoECusto(): array
    {
        $admin = fn () => PermissoesFinanceiro::administra(auth()->user());

        return [
            self::make('preco')->label('Preço para o paciente')->disabled(fn () => ! $admin())
                ->helperText('Já vem preenchido ao cobrar.'),
            self::make('custo')->label('Custo para a clínica')->visible($admin)
                ->helperText('Só o administrador vê.'),
        ];
    }
}
