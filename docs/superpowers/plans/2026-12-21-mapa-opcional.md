# Mapa de aplicação opcional — plano

**Spec:** `docs/superpowers/specs/2026-12-21-mapa-opcional-design.md`. Execução direta na sessão (implementação já aprovada).

## Interfaces
- Migration: `ficha_modelos.usa_mapa` bool default true; `fichas.usa_mapa` bool nulo; `fichas.mapa_unidade` string(2) nulo.
- `Ficha::usaMapa(): bool`; `Ficha::tipoPlano()` passa a considerar `mapa_unidade` quando o modelo é "Sem plano".
- `FichaFluxo::adicionarMapa(Ficha $ficha, User $por, ?string $unidade = null): Ficha`
- `FichaFluxo::removerMapa(Ficha $ficha, User $por): Ficha`

## Tarefas
1. Testes em `tests/Feature/MapaOpcionalTest.php` (falhando).
2. Domínio e telas: migration, `FichaModelo`, `Ficha`, `FichaFluxo`, chave no `FichaModeloResource`, ações em `VerFicha` e `Aplicacao`, `mapa-pontos.blade.php` com `$semMapa`.
3. `resources/views/pdf/ficha.blade.php`: sem rosto nem tabela quando `! usaMapa()`.
4. Manual e notas 0.20.0.
5. Pest completo, migrar, conferir no navegador.

## Atenção
Ficha antiga sem a chave no retrato; pontos enviados com mapa desligado; nova versão mantém o ajuste; recepção não adiciona; ficha finalizada não muda.
