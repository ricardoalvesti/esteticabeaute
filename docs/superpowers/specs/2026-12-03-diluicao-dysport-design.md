# Calculadora de diluição: exceção do Dysport

**Data:** 03/12/2026 · **Tamanho:** mudança pequena · **Situação:** proposta aceita na conversa (fator à escolha, 2,5 selecionado)

## Intenção
O Dysport usa unidades Speywood. Para calcular o diluente, o frasco é primeiro convertido por um fator; sem isso, um frasco de 500 U em seca daria 5 mL.

**Origem do fator:** captura de tela de uma resposta de assistente de IA enviada pelo usuário (relação de 2,5 a 3). Não é fonte oficial: **conferir na bula ou com o profissional responsável antes de publicar**.

## Regra
`diluente (mL) = unidades no frasco ÷ fator do produto ÷ 100 × fator do tipo`

Fator do produto: 1 (Botox / Botulift / Xeomin) ou, no Dysport, 2,5 ou 3.

## Tela
```
Produto:             [ Botox / Botulift / Xeomin ]  [ Dysport ]
Fator do Dysport:    [ 2,5 ]  [ 3 ]                 (só com Dysport)
Tipo de diluição:    [ Seca (1:1) ]  [ Molhada (1:2) ]
Unidades no frasco:  [____]  atalhos conforme o produto
Diluente (mL):       [____]  0,5 · 1 · 2 · 3 · 4 mL
Dose desejada:       [____]  na unidade do produto
```

## Comportamento
1. Abre em Botox / Botulift / Xeomin, que funciona como hoje.
2. Atalhos do frasco: 50, 100, 150, 200, 300 e 500 U no padrão; 300 e 500 U no Dysport.
3. Trocar o produto esvazia frasco, diluente e dose, para uma dose de uma unidade não ser usada na outra (decisão minha).
4. O fator volta a 2,5 ao escolher Dysport e ao limpar. Trocar o fator recalcula o diluente.
5. Ajuste manual, identificação do tipo e aviso de fora do padrão consideram o produto e o fator escolhidos.
6. Com Dysport, dose, concentração e frasco aparecem como "U Speywood", com o aviso: "Unidades Speywood não são intercambiáveis com outras marcas. Confira a bula."
7. O sistema não converte dose entre marcas.
8. **Limpar** volta ao produto padrão, Seca e fator 2,5.

## Abordagens
| Abordagem | Troca | Decisão |
|---|---|---|
| Fator fixo em 2,5 | Menos um toque, sem cobrir protocolos 3:1 | Descartada pelo usuário |
| Fator à escolha, 2,5 selecionado | Um controle a mais, só no Dysport | **Escolhida pelo usuário** |
| Campo livre para o fator | Flexível, mas fácil de errar | Descartada |

## Critérios de aceite
| Dysport | Fator | Seca | Molhada |
|---|---|---|---|
| 500 U | 2,5 | 2 mL (250 U/mL) | 4 mL (125 U/mL) |
| 300 U | 2,5 | 1,2 mL (250 U/mL) | 2,4 mL (125 U/mL) |
| 500 U | 3 | 1,67 mL (299,4 U/mL) | 3,33 mL (150,15 U/mL) |
| 300 U | 3 | 1 mL (300 U/mL) | 2 mL (150 U/mL) |

- 500 U, fator 2,5, seca, dose de 10 U Speywood: 0,04 mL (4 marcas).
- No fator 3 com 500 U, a concentração reflete o diluente arredondado, que é o que se aspira.
- Botox / Botulift / Xeomin com 150 U: 1,5 mL e 3 mL, como hoje.

## Fora do escopo
Mapa de aplicação, fichas, outras marcas (como Nabota) e leitura de "1.000".

## Entrega
Testes, manual e notas da versão **0.14.0**.
