# Módulo Financeiro e Fiscal — desenho e plano de implementação

Data: 21/12/2026 · Situação: fase 1 entregue na 0.21.0 (`f73036f`); fase 2 entregue na 0.24.0 (`59f438d`); fase 3 implementada na 0.25.0, plano em `docs/superpowers/plans/2026-12-22-v0.25.0-financeiro-fase3-estoque.md`; fase 4 implementada na 0.26.0, plano em `docs/superpowers/plans/2026-12-22-v0.26.0-financeiro-fase4-despesas.md`; fase 5 implementada na 0.27.0, plano em `docs/superpowers/plans/2026-12-22-v0.27.0-financeiro-fase5-comissoes.md`; fase 6 implementada na 0.28.0, plano em `docs/superpowers/plans/2026-12-22-v0.28.0-financeiro-fase6-base-fiscal.md`

## 1. Objetivo

A clínica cobra procedimentos, exames, produtos e pacotes, acompanha o que recebe e o que paga, sabe a margem e a comissão, e emite a nota sem sair do E&S.

## 2. Decisões já tomadas

| Assunto | Decisão |
|---|---|
| Emissão | API de um parceiro **e** comunicação direta com o governo (Emissor Nacional para NFS-e, SEFAZ para NFC-e). A documentação do parceiro será enviada depois. |
| Notas | NFS-e (serviço) e NFC-e (produto) na primeira versão fiscal. |
| Produtos | Compras com fornecedor, custo, lote e validade. A baixa de estoque é opcional. |
| Financeiro | Vendas, parcelas e a receber, despesas e contas a pagar, comissão, pacotes de sessões. |

## 3. O que existe hoje

- `Procedimento` e `Exame` são só cadastros: **não há preço** nem dado fiscal.
- `Produto` e `Marca` têm descrição e unidade (U ou mL): não há custo, preço, fornecedor nem estoque.
- `MapaAplicacao` já registra produto, lote e validade: é o ponto natural da baixa do que se usa no procedimento.
- `Atendimento` tem a situação **Realizado**: é o ponto natural para cobrar.
- `Paciente` tem CPF, mas não tem endereço.
- O cofre de credenciais por clínica está no roadmap (README) e ainda não existe.

## 4. Formas de construir

| Opção | Como é | Prós | Contras |
|---|---|---|---|
| **A. Módulo próprio dentro do E&S, com emissor por "conectores" (escolhida)** | Financeiro em `app/Domain/Financeiro`; fiscal em `app/Domain/Fiscal` com uma interface e um conector por canal | Uma tela só, mesmo isolamento por clínica, troca de canal sem mexer na venda | Mais código para manter |
| B. Integrar um ERP pronto | E&S manda as vendas para outro sistema | Menos desenvolvimento | Dois cadastros, dois acessos, não cumpre "emitir pelo próprio sistema" |
| C. Serviço fiscal separado | Aplicação à parte só para notas | Isola a parte sensível | Infraestrutura a mais sem necessidade neste porte |

## 5. Desenho

### 5.1 Como o dinheiro anda

```
Atendimento "Realizado" ──► [Cobrar] ──► Venda (itens: procedimento, exame, produto, pacote)
                                            ├─► Parcelas a receber ──► Recebimentos
                                            ├─► Comissão do profissional
                                            ├─► Baixa de estoque (se ligada)
                                            └─► Notas: serviços → NFS-e · produtos → NFC-e
Compra do fornecedor ──► Entrada no estoque + Conta a pagar
```

Uma venda com procedimento e produto gera **duas notas**.

**Usado no procedimento não é o mesmo que vendido.** A toxina aplicada faz parte do serviço: dá baixa no estoque e entra no custo, mas não vira NFC-e. O creme levado para casa é venda: entra na NFC-e.

### 5.2 Tabelas novas e alteradas

Todas com `conta_id`, `PertenceAConta` e `Rls::proteger` (filhas: `Rls::protegerFilha`).

| Grupo | Tabelas |
|---|---|
| Preços | `procedimentos` e `exames` ganham preço e custo; `produtos` ganha custo, preço de venda, código de barras e `controla_estoque` |
| Vendas | `vendas`, `venda_itens`, `parcelas`, `recebimentos`, `formas_pagamento` (com taxa e prazo) |
| Pacotes | `pacotes`, `pacote_itens`, `pacientes_pacotes`, `sessoes_consumidas` |
| Compras e estoque | `fornecedores`, `compras`, `compra_itens` (lote, validade, custo), `estoque_movimentos` |
| Despesas | `categorias_despesa`, `despesas` (vencimento, pagamento, repetição) |
| Comissão | `regras_comissao`, `comissoes`, `fechamentos_comissao` |
| Fiscal | `configuracoes_fiscais`, `notas_fiscais`, `nota_eventos`, `series_fiscais`, `credenciais_fiscais` (cifradas) |

### 5.3 Regras

- **Valores** em `decimal(12,2)`, calculados em centavos, sem `float`.
- **Fotografia na venda:** cada item guarda descrição, preço, custo e comissão do momento. Mudar o cadastro não altera o passado.
- **Nada se apaga:** venda, recebimento e nota são cancelados ou estornados, com quem e quando.
- **Estoque opcional:** uma chave na clínica ("Controlar estoque") e outra por produto. Desligada, a compra guarda o custo e não há saldo. O saldo vem dos movimentos, saindo primeiro o lote que vence antes. Saldo zerado avisa, não bloqueia.
- **Pacotes:** a venda cria o saldo de sessões; cada atendimento realizado baixa uma, sem nova cobrança.
- **Comissão:** percentual ou valor, por profissional e/ou procedimento. A clínica escolhe se libera na realização ou no recebimento, e se desconta taxa da maquininha e custo.
- **Acesso (proposta):** Recepção vende e recebe. Profissional vê a própria comissão. Só o Administrador vê custo, margem, despesas, resultado e configuração fiscal.
- **Datas:** vencimento e competência usam `Fuso::hoje()`; emissão grava com `now()`.

### 5.4 Fiscal

**Uma interface, vários conectores.**

```
EmissorFiscal (emitir · consultar · cancelar · baixar PDF/XML)
  ├─ Simulado     (desenvolvimento, testes e demonstração)
  ├─ Parceiro     (API do parceiro: NFS-e e NFC-e)
  ├─ NfseNacional (direto no Emissor Nacional)
  └─ NfceSefaz    (direto na SEFAZ)
```

- A clínica escolhe o canal **por tipo de nota**.
- **Sem troca automática de canal** quando há falha: isso pode gerar nota em duplicidade. A troca é manual, e só para notas sem resposta pendente no canal anterior.
- Emissão sempre em fila (Horizon). Situações: `pendente → enviando → autorizada | rejeitada → cancelada`. Antes de reenviar, consultar; a mesma venda nunca ganha dois números.
- Erros mostrados em português simples, com o campo a corrigir.
- XML e PDF guardados no disco privado `docs`, com backup. O prazo de guarda é confirmado com o contador.
- **Certificado A1 e CSC:** dependem do cofre (chave privada só no `worker`), que passa a ser pré-requisito.
- **Discrição:** a descrição na nota é genérica e editável, sem informação de saúde do paciente.
- **Direto no governo:** NFC-e com `nfephp-org/sped-nfe`; NFS-e Nacional com cliente próprio ou biblioteca da comunidade (avaliar licença, atividade e testes, pois não achei pacote oficial da nfephp-org). A SEFAZ varia por estado: começar por **um** estado.
- **Cadastro fiscal:** clínica (CNPJ, inscrição municipal e estadual, regime, município, série, certificado, CSC); procedimento e exame (código de tributação nacional, NBS, alíquota de ISS); produto (NCM, CFOP, CSOSN/CST, origem); paciente (endereço, opcional). IBS e CBS entram desde o início.

## 6. Fases

Cada fase é uma entrega utilizável, com plano detalhado próprio, testes (inclusive de RLS), manual e notas da versão atualizados.

| Fase | Versão | Entrega | Pronto quando |
|---|---|---|---|
| 1 | 0.21 | Preços, venda, formas de pagamento, parcelas, recebimento, **Cobrar** no atendimento | Do atendimento ao recebido em poucos toques; lista de atrasados |
| 2 | 0.24 | Pacotes de sessões | Vender 10, usar 1, ver 9 na ficha do paciente |
| 3 | 0.25 | Fornecedores, compras, estoque opcional, margem, aviso de validade | Compra entra; venda ou aplicação dá baixa; margem aparece |
| 4 | 0.26 | Despesas, contas a pagar, resultado do mês, exportação CSV | Resultado = recebido − pago, por período e categoria |
| 5 | 0.27 | Comissões e fechamento | Relatório por profissional, sem pagar duas vezes |
| 6 | 0.28 | Cofre, configuração fiscal, campos fiscais, interface com conector **Simulado** | Fluxo completo de nota sem falar com o governo |
| 7 | 0.29 | NFS-e real: primeiro canal (emitir, consultar, cancelar, PDF) | Nota autorizada em homologação e depois em uma clínica piloto |
| 8 | 0.30 | NFC-e real: primeiro canal, contingência e inutilização | Venda de produto gera NFC-e autorizada no estado piloto |
| 9 | 0.31+ | Segundo canal para NFS-e e NFC-e | As duas vias funcionam, escolhidas por clínica |

**Ordem dos canais nas fases 7 e 8:** se a documentação do parceiro chegar antes da fase 7, ele vai primeiro (menos risco). Senão, começa pelo Emissor Nacional, que tem documentação pública.

**Se a nota for urgente:** as fases 6, 7 e 8 podem vir logo depois da fase 1, que é a única de que dependem.

## 7. Prazos fiscais que pesam no desenho

Levantados em 21/12/2026 em sites de contabilidade e fornecedores, **não no texto oficial**. Confirmar com o contador.

- Desde **01/11/2026**, ME e EPP do Simples emitem NFS-e pelo padrão nacional ([Resolução CGSN 191/2026, resumo](https://crcms.org.br/nfs-e-nacional-para-empresas-do-simples-e-adiada-para-novembro/)).
- IBS e CBS na nota para o Simples: NFS-e a partir de **01/01/2027**, NF-e e NFC-e a partir de **01/03/2027** ([resumo](https://faznota.com.br/blog/simples-nacional-emite-com-ibs-cbs-2027.php), [ondas](https://simplifique.contmatic.com.br/blogs/obrigatoriedade-ibs-cbs-documentos-fiscais-4-ondas-2026)).
- Documentação oficial da API: [gov.br/nfse](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica). A transmissão exige certificado ICP-Brasil.

## 8. Riscos

| Risco | Tratamento |
|---|---|
| Quatro conectores reais para manter, com regras que mudam | Interface única, testes por conector, um canal de cada vez |
| Nota em duplicidade | Controle de envio, consulta antes de reenviar, sem troca automática |
| Vazamento de certificado | Cofre por clínica, chave privada só no `worker`, nunca em log |
| Município fora do padrão nacional (empresas fora do Simples) | Atender pelo parceiro; verificar caso a caso |
| Tributação errada | Valores padrão validados pelo contador; o sistema não adivinha imposto |

## 9. Fora desta versão

NF-e modelo 55, importação de XML de compra, integração com maquininha ou banco (Pix automático, boleto), conciliação bancária, exportação para sistema contábil.

## 10. O que falta para começar

Para as fases 1 a 5: a aprovação deste desenho.

Antes das fases fiscais:
1. Documentação da API do parceiro e acesso de teste.
2. Estado e município da clínica piloto, e o regime tributário dela.
3. Certificado A1 de teste, inscrições municipal e estadual, CSC de homologação.
4. Um contador para validar códigos, alíquotas e **quando emitir a nota de um pacote** (na venda ou a cada sessão).

A decidir, sem travar o início: o módulo vem em todos os planos ou é cobrado à parte? A proposta é deixar uma chave por plano, ligada em todos até a decisão.
