# Calculadora de diluição: seca e molhada

**Data:** 03/12/2026 · **Tamanho:** mudança pequena · **Situação:** aprovado e implementado (0.13.0)

## Intenção
Facilitar o uso: o profissional escolhe o preparo e o frasco, e o diluente já vem calculado.

## Regra

| Tipo | Regra | Exemplo (frasco de 150 U) | Na seringa de 1 mL (100 marcas) |
|---|---|---|---|
| Seca (1:1) | 1 mL de soro a cada 100 U | 1,5 mL | 1 U = 1 marca |
| Molhada (1:2) | 2 mL de soro a cada 100 U | 3 mL | 1 U = 2 marcas |

`diluente (mL) = unidades no frasco ÷ 100 × fator` (seca = 1, molhada = 2).
Concentração, volume a aspirar, marcas e rendimento seguem as fórmulas atuais.

## Tela

```
Tipo de diluição:     [ Seca (1:1) ]  [ Molhada (1:2) ]
Unidades no frasco:   [____]  50 · 100 · 150 · 200 · 300 · 500 U
Diluente (mL):        [____]  0,5 · 1 · 2 · 3 · 4 mL
Dose desejada (U):    [____]
```

## Comportamento
1. A tela abre com **Seca** selecionada.
2. Trocar o tipo ou as unidades do frasco (botão ou digitação) recalcula o diluente e substitui um ajuste manual.
3. O diluente pode ser editado, pelo campo ou pelos botões.
4. Se o valor editado corresponder ao **outro** tipo, a seleção passa para ele.
5. Se não corresponder a nenhum, nenhum tipo fica destacado e aparece o aviso: "Diluente fora do padrão. Para este frasco: seca X mL, molhada Y mL." A conta continua sendo feita com o valor digitado. O último tipo escolhido vale para o próximo recálculo.
6. Frasco vazio ou inválido: o diluente fica vazio.
7. **Limpar** esvazia os campos e volta para Seca.

## Abordagens

| Abordagem | Troca | Decisão |
|---|---|---|
| Regra no domínio (`TipoDiluicao`, junto de `Diluicao`), tela só chama | Testável sem tela e reaproveitável no mapa e nas fichas | **Escolhida** (decisão técnica minha) |
| Regra direto na página da calculadora | Menos código, mas teria de ser copiada se for para o mapa | Descartada |

Sobre o diluente, a escolha do usuário foi **preencher e permitir editar**, em vez de calcular e travar.

## Arquivos
- `app/Domain/Aplicacao/TipoDiluicao.php` (novo): fator, rótulo, diluente para um frasco e identificação do tipo por um diluente (tolerância de 0,005 mL).
- `app/Filament/Clinica/Pages/CalculadoraDiluicao.php`: tipo selecionado e recálculo.
- `resources/views/filament/pages/calculadora-diluicao.blade.php`: seletor, novos botões e aviso. Alvos de toque de 44px ou mais.
- `tests/Feature/MapaAplicacaoTest.php`: regra e comportamento da tela.
- `resources/ajuda/manual-do-usuario.md` e `resources/ajuda/notas-da-versao.md` (versão **0.13.0**).

## Critérios de aceite

| Entrada | Diluente | Concentração |
|---|---|---|
| 150 U, seca | 1,5 mL | 100 U/mL |
| 150 U, molhada | 3 mL | 50 U/mL |
| 300 U, seca | 3 mL | 100 U/mL |
| 300 U, molhada | 6 mL | 50 U/mL |

- Dose de 4 U: seca = 0,04 mL (4 marcas); molhada = 0,08 mL (8 marcas).
- 150 U em seca, diluente trocado para 3 mL: passa para Molhada, sem aviso.
- 150 U com diluente de 2 mL: aviso de fora do padrão, concentração de 75 U/mL.

## Fora do escopo
- Mapa de aplicação e fichas (seus campos de frasco e diluente não mudam).
- Sugestão de dose.
- Leitura de números com separador de milhar ("1.000" é lido como 1): problema já existente, não tratado aqui.
