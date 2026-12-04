# Diluição seca e molhada Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Na calculadora de diluição, o profissional escolhe seca (1:1) ou molhada (1:2) e o frasco, e o diluente vem calculado, podendo ser editado.

**Architecture:** A regra fica no domínio, em um enum `TipoDiluicao` ao lado de `Diluicao`. A página Livewire `CalculadoraDiluicao` guarda o tipo selecionado e recalcula o diluente; o Blade só exibe.

**Tech Stack:** Laravel 12, Filament 4, Livewire, Pest.

**Spec:** `docs/superpowers/specs/2026-12-03-diluicao-seca-molhada-design.md`

## Global Constraints

- `diluente (mL) = unidades no frasco ÷ 100 × fator` (seca = 1, molhada = 2).
- Tolerância para identificar o tipo: 0,005 mL.
- Botões do frasco: 50, 100, 150, 200, 300, 500 U. Botões do diluente: 0,5, 1, 2, 3, 4 mL.
- A tela abre com Seca. Alvos de toque ≥ 44px.
- Textos em português do Brasil, linguagem simples. Dados de teste fictícios.
- Mapa de aplicação e fichas não mudam. A leitura de "1.000" não é tratada.
- Versão **0.13.0**.
- Commits só com autorização do usuário.
- Testes: `docker compose exec app php -d memory_limit=512M vendor/bin/pest`

## Review Focus

1. Diluente digitado como "1,50" ou "1.5" com 150 U: reconhecido como seca, sem aviso (Task 2).
2. Frasco quebrado (33 U): o valor preenchido, arredondado a 2 casas, não pode gerar aviso de fora do padrão (Task 1).
3. Frasco muito grande (100000 U): o diluente preenchido não leva separador de milhar ("1000", nunca "1.000") (Task 2).
4. Frasco apagado ou texto: diluente fica vazio, sem erro (Task 2).
5. Tipo inválido enviado pelo navegador: ignorado, sem erro (Task 2).

---

### Task 1: Regra no domínio

**Files:**
- Create: `app/Domain/Aplicacao/TipoDiluicao.php`
- Test: `tests/Feature/MapaAplicacaoTest.php`

**Interfaces:**
- Produces: `enum TipoDiluicao: string` com `Seca = 'seca'`, `Molhada = 'molhada'`, e:
  - `fator(): float`
  - `rotulo(): string` ("Seca (1:1)", "Molhada (1:2)")
  - `diluenteMl(float $frascoUnidades): float` (sem arredondar)
  - `static identificar(float $frascoUnidades, float $diluenteMl): ?self` (null se frasco ou diluente ≤ 0, ou se fora da tolerância)

- [ ] **Step 1: Escrever os testes** (acrescentar `use App\Domain\Aplicacao\TipoDiluicao;`)

```php
it('calcula o diluente de cada tipo', function (int $u, float $seca, float $molhada) {
    expect(TipoDiluicao::Seca->diluenteMl($u))->toBe($seca)
        ->and(TipoDiluicao::Molhada->diluenteMl($u))->toBe($molhada);
})->with([[150, 1.5, 3.0], [300, 3.0, 6.0]]);

it('identifica o tipo pelo diluente', function () {
    expect(TipoDiluicao::identificar(150, 1.5))->toBe(TipoDiluicao::Seca)
        ->and(TipoDiluicao::identificar(150, 3))->toBe(TipoDiluicao::Molhada)
        ->and(TipoDiluicao::identificar(150, 2))->toBeNull()
        ->and(TipoDiluicao::identificar(0, 0))->toBeNull()
        ->and(TipoDiluicao::identificar(33.3, 0.33))->toBe(TipoDiluicao::Seca)
        ->and(TipoDiluicao::identificar(33, 0.66))->toBe(TipoDiluicao::Molhada);
});
```

- [ ] **Step 2: Rodar e ver falhar** — comando de testes com `--filter=diluente`. Esperado: FAIL, classe `TipoDiluicao` não encontrada.
- [ ] **Step 3: Criar o enum** com as assinaturas acima. Na comparação, somar uma folga de `1e-9` à tolerância. Ajustar o comentário de `Diluicao` só se necessário: ela continua sem sugerir dose.
- [ ] **Step 4: Rodar e ver passar** — mesmo comando. Esperado: PASS.
- [ ] **Step 5: Commit** (se autorizado) — `feat: regra de diluição seca e molhada`

---

### Task 2: Tela, ajuda e versão

**Files:**
- Modify: `app/Filament/Clinica/Pages/CalculadoraDiluicao.php`
- Modify: `resources/views/filament/pages/calculadora-diluicao.blade.php`
- Modify: `resources/ajuda/manual-do-usuario.md` (seção "Calculadora de diluição")
- Modify: `resources/ajuda/notas-da-versao.md` (nova entrada no topo)
- Test: `tests/Feature/MapaAplicacaoTest.php`

**Interfaces:**
- Consumes: `TipoDiluicao` (Task 1); `Diluicao::tente()`, `Diluicao::numero()`.
- Produces, na página:
  - `public string $tipo = 'seca'`
  - `escolherTipo(string $tipo): void` (ignora valor inválido; recalcula o diluente)
  - `escolher(string $campo, string $valor): void` (passa a aplicar os mesmos efeitos da digitação)
  - `updatedFrasco(): void`: preenche o diluente pelo tipo, ou esvazia se o frasco não for > 0
  - `updatedDiluente(): void`: se o valor corresponder a um tipo, seleciona esse tipo; senão mantém `$tipo`
  - `getTipoDestacadoProperty(): ?TipoDiluicao`: sem `diluicao`, o tipo selecionado; com ela, o identificado (null = fora do padrão)
  - `limpar()` também volta `$tipo` para `'seca'`

O diluente preenchido usa vírgula, até 2 casas, sem zeros inúteis e **sem separador de milhar** (não usar `Diluicao::formatar`).

- [ ] **Step 1: Escrever os testes** (acrescentar `use App\Filament\Clinica\Pages\CalculadoraDiluicao;` e `use Livewire\Livewire;`)

```php
function naCalculadora(Closure $teste): void
{
    $conta = criarConta();
    test()->actingAs(criarUsuario($conta));
    comoConta($conta, fn () => $teste(Livewire::test(CalculadoraDiluicao::class)));
}

it('preenche o diluente pelo tipo e pelo frasco', fn () => naCalculadora(function ($tela) {
    $tela->assertSet('tipo', 'seca')
        ->set('frasco', '150')->assertSet('diluente', '1,5')
        ->call('escolherTipo', 'molhada')->assertSet('diluente', '3')
        ->call('escolher', 'frasco', '300')->assertSet('diluente', '6')
        ->set('dose', '4')->assertSee('50 U/mL')->assertSee('0,08 mL')
        ->call('limpar')->assertSet('tipo', 'seca')->assertSet('diluente', '');
}));

it('aceita ajuste do diluente e avisa fora do padrão', fn () => naCalculadora(function ($tela) {
    $tela->set('frasco', '150')
        ->call('escolher', 'diluente', '3')->assertSet('tipo', 'molhada')->assertDontSee('Diluente fora do padrão')
        ->set('diluente', '1.5')->assertSet('tipo', 'seca')
        ->set('diluente', '1,50')->assertDontSee('Diluente fora do padrão')
        ->set('diluente', '2')->assertSet('tipo', 'seca')
        ->assertSee('Diluente fora do padrão. Para este frasco: seca 1,5 mL, molhada 3 mL.')->assertSee('75 U/mL')
        ->set('frasco', '300')->assertSet('diluente', '3');
}));

it('lida com frasco vazio, enorme e tipo inválido', fn () => naCalculadora(function ($tela) {
    $tela->set('frasco', '100000')->assertSet('diluente', '1000')
        ->set('frasco', 'abc')->assertSet('diluente', '')
        ->set('frasco', '')->assertSet('diluente', '')
        ->call('escolherTipo', 'outro')->assertSet('tipo', 'seca');
}));
```

- [ ] **Step 2: Rodar e ver falhar** — comando de testes com `tests/Feature/MapaAplicacaoTest.php`. Esperado: FAIL nos três testes novos.
- [ ] **Step 3: Implementar a página** conforme as Interfaces.
- [ ] **Step 4: Ajustar o Blade:**
  - Acima dos três campos, rótulo "Tipo de diluição" e um botão por `TipoDiluicao::cases()`, com `wire:click="escolherTipo(...)"`, `color="primary"` no destacado e `gray` no outro, e `aria-pressed`.
  - Novas listas de botões (ver Global Constraints). Botões de tipo e de valores com `class="min-h-11"`.
  - Placeholders: frasco "Ex.: 150", diluente "Ex.: 1,5".
  - Aviso abaixo dos campos, quando há `diluicao` e nenhum tipo destacado, com o texto exato: `Diluente fora do padrão. Para este frasco: seca X mL, molhada Y mL.`
  - Descrição da seção: "Escolha o tipo e as unidades do frasco: o diluente vem calculado e pode ser ajustado. Os valores são sempre decisão do profissional."
- [ ] **Step 5: Rodar e ver passar** — suíte completa. Esperado: tudo PASS.
- [ ] **Step 6: Atualizar a ajuda.** Manual: tipos, regra (1 mL ou 2 mL a cada 100 U), exemplo de 150 U (1,5 mL e 3 mL), novos botões, edição e aviso. Notas: `## 0.13.0 — 03/12/2026` no topo, com os mesmos pontos em linguagem simples.
- [ ] **Step 7: Conferir na tela.** `node node_modules/vite/bin/vite.js build` e `docker compose exec app php artisan octane:reload`; abrir `/calculadora-de-diluicao` e conferir os critérios de aceite da spec, inclusive em largura de celular.
- [ ] **Step 8: Commit** (se autorizado) — `feat: v0.13.0 diluição seca e molhada na calculadora`
