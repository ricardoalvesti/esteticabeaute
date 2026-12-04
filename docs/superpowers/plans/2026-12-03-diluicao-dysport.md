# Diluição do Dysport Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A calculadora calcula o diluente do Dysport convertendo o frasco por um fator escolhido (2,5 ou 3).

**Architecture:** `TipoDiluicao` não muda: a página passa a ele as unidades convertidas (`frasco ÷ fator do produto`). A conta de concentração e dose continua com as unidades do próprio frasco.

**Tech Stack:** Laravel 12, Filament 4, Livewire, Pest.

**Spec:** `docs/superpowers/specs/2026-12-03-diluicao-dysport-design.md`

## Global Constraints
- `diluente (mL) = unidades no frasco ÷ fator do produto ÷ 100 × fator do tipo`; fator 1 no padrão, 2,5 (inicial) ou 3 no Dysport.
- Aviso exato: "Unidades Speywood não são intercambiáveis com outras marcas. Confira a bula."
- Alvos de toque ≥ 44px. Português simples. Nada de conversão de dose. Mapa e fichas não mudam.
- Versão **0.14.0**. Commit só com autorização.
- Testes: `docker compose exec app php -d memory_limit=512M vendor/bin/pest`

## Review Focus
1. Dose digitada no produto padrão e troca para Dysport: dose esvaziada.
2. Produto ou fator inválido vindo do navegador: ignorado.
3. Fator 3 com 500 U: "1,67" é reconhecido como seca, sem aviso.
4. Diluente ajustado no Dysport (5 mL com 500 U): aviso com "seca 2 mL, molhada 4 mL".
5. Fator enviado com o produto padrão: não altera o diluente.

### Task 1: Dysport na calculadora

**Files:**
- Modify: `app/Filament/Clinica/Pages/CalculadoraDiluicao.php`
- Modify: `resources/views/filament/pages/calculadora-diluicao.blade.php`
- Modify: `resources/ajuda/manual-do-usuario.md`, `resources/ajuda/notas-da-versao.md`
- Test: `tests/Feature/MapaAplicacaoTest.php`

**Interfaces:**
- Consumes: `TipoDiluicao::diluenteMl()`, `TipoDiluicao::identificar()`, helper de teste `naCalculadora()`.
- Produces, na página:
  - `public string $produto = 'padrao'` (`'padrao'` ou `'dysport'`), `public string $fator = '2.5'` (`'2.5'` ou `'3'`)
  - `escolherProduto(string $produto): void`: ignora inválido; se mudar, esvazia frasco, diluente e dose e volta o fator a `'2.5'`
  - `escolherFator(string $fator): void`: só no Dysport e com valor válido; recalcula o diluente
  - `unidadesConvertidas(): float` (privado): `Diluicao::numero($frasco)`, dividido por `(float) $fator` no Dysport; usado para preencher, identificar o tipo e montar o aviso de fora do padrão

- [ ] **Step 1: Escrever os testes**

```php
it('calcula o diluente do Dysport pelo fator', fn () => naCalculadora(function ($tela) {
    $tela->set('frasco', '150')->set('dose', '4')
        ->call('escolherProduto', 'dysport')->assertSet('frasco', '')->assertSet('dose', '')->assertSet('fator', '2.5')
        ->set('frasco', '500')->assertSet('diluente', '2')->assertSee('250 U Speywood/mL')
        ->assertSee('Unidades Speywood não são intercambiáveis com outras marcas. Confira a bula.')
        ->set('dose', '10')->assertSee('0,04 mL')
        ->call('escolherTipo', 'molhada')->assertSet('diluente', '4')
        ->call('escolherTipo', 'seca')->call('escolherFator', '3')->assertSet('diluente', '1,67')->assertDontSee('Diluente fora do padrão')
        ->call('escolher', 'frasco', '300')->assertSet('diluente', '1')
        ->call('limpar')->assertSet('produto', 'padrao')->assertSet('fator', '2.5');
}));

it('protege o Dysport de ajustes e valores inválidos', fn () => naCalculadora(function ($tela) {
    $tela->set('frasco', '150')->call('escolherFator', '3')->assertSet('diluente', '1,5')
        ->call('escolherProduto', 'outro')->assertSet('produto', 'padrao')
        ->call('escolherProduto', 'dysport')->call('escolherFator', '9')->assertSet('fator', '2.5')
        ->set('frasco', '500')->set('diluente', '5')
        ->assertSee('Diluente fora do padrão. Para este frasco: seca 2 mL, molhada 4 mL.');
}));
```

- [ ] **Step 2: Rodar e ver falhar** — testes com `tests/Feature/MapaAplicacaoTest.php`. Esperado: FAIL nos dois novos.
- [ ] **Step 3: Implementar a página** conforme as Interfaces. `$produto` e `$fator` com `#[Locked]`, pois só mudam pelos métodos.
- [ ] **Step 4: Ajustar o Blade:** botões de produto ("Botox / Botulift / Xeomin", "Dysport") e, no Dysport, de fator ("2,5", "3"), com `aria-pressed` e `min-h-11`; atalhos do frasco por produto; no Dysport, "U Speywood" no lugar de "U" nos rótulos e resultados, e o aviso.
- [ ] **Step 5: Rodar e ver passar** — suíte completa. Esperado: tudo PASS.
- [ ] **Step 6: Ajuda:** manual (produto, fator, exemplo de 500 U, aviso) e notas `## 0.14.0 — 03/12/2026`.
- [ ] **Step 7: Conferir na tela:** build com `docker run --rm --network none -v <pasta do projeto>:/app -w /app node:22 node node_modules/vite/bin/vite.js build`, `docker compose exec app php artisan octane:reload`, e os critérios de aceite em desktop e celular.
- [ ] **Step 8: Commit** (se autorizado) — `feat: v0.14.0 diluição do Dysport`
