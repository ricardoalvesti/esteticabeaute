# Relatórios (v0.30.0 e v0.33.0)

Aprovado em 23/12/2026. Mockup: `docs/mockups/mockups-v0.30-relatorios.html` (formato B, "Lista ao lado").

Marcas: **[pedido]** veio do dono do produto; **[proposta]** é sugestão minha, para confirmar.

## Intenção
- **[pedido]** Um menu novo de relatórios que tenham valor para a clínica, baixáveis em CSV, Excel e PDF. Exemplo dado: pacientes atendidos, procedimentos executados e seus valores.
- **[pedido]** Tela com a lista de relatórios ao lado.
- **[proposta]** Cada relatório responde a uma pergunta e, quando cabe, leva a uma ação (cobrar, remarcar, chamar no WhatsApp).

## Fora do escopo
Montador de relatórios livre, envio automático por e-mail, gráficos elaborados, relatórios no backoffice. A tela Resultado e o CSV dela continuam como estão.

## O que seria um fracasso
- Total diferente do que outra tela do sistema mostra, sem explicação.
- Alguém baixar dado que não pode ver na tela.
- Precisar configurar filtros antes de ver qualquer coisa.

## Entregas
**v0.30.0:** a tela, os três formatos, o registro de quem baixou e seis relatórios.

| Relatório | Uma linha por | Colunas | Resumo |
|---|---|---|---|
| Atendimentos realizados | procedimento executado | paciente, data e hora, procedimento, profissional, cobrança, valor | atendimentos, pacientes diferentes, valor |
| Procedimentos mais feitos | procedimento | barra, quantidade, valor médio, valor | total feito, o mais feito |
| Retornos a combinar | paciente e procedimento | última vez, retorno previsto, situação, WhatsApp | para combinar, atrasados |
| Atendidos e não cobrados | atendimento | paciente, data, procedimento, profissional, preço de tabela atual | quantidade, soma pela tabela |
| Quem está devendo | parcela em aberto | paciente, venda, vencimento, dias de atraso, falta pagar, WhatsApp | em aberto, já vencido |
| Produção por profissional | profissional | barra, atendimentos, pacientes, valor | atendimentos, valor |

**v0.33.0** (prevista antes como 0.31.0): faltas e cancelamentos; pacientes que não voltaram (6 meses ou mais); aniversariantes do mês; recebimentos; pacotes com sessões a usar; produtos e lotes aplicados. Colunas como no mockup.

## Tela
- Página única "Relatórios", `$slug = 'relatorios'`, sem grupo: o menu flutuante já põe itens sem grupo direto na barra. No celular, entra pelo ☰.
- Computador: lista à esquerda por assunto (Atendimentos, Pacientes, Dinheiro, Segurança), relatório à direita. Assunto sem relatório visível não aparece.
- Celular: a lista vira um seletor no topo, e cada linha da tabela vira um bloco.
- Abre em Atendimentos realizados, **Este mês**, toda a equipe. O relatório escolhido fica no endereço (`?r=`). Busca e filtros não, porque podem conter nome de paciente.
- Períodos: Hoje, 7 dias, Este mês, Mês passado, Escolher datas (no máximo 12 meses). Retornos e devedores mostram a situação de hoje, sem período.
- Filtro de profissional em atendimentos, procedimentos e não cobrados. Busca por texto em todos.
- 50 linhas por página. Resumo e total são sempre do filtro inteiro, não da página.
- Sem resultado: "Nada neste período. Tente outras datas."

## Regras de valor
1. **Atendimentos realizados** considera só `status = realizado`, pela `data_hora` (horário de relógio, com `Fuso`).
2. Atendimento com venda ativa: uma linha por item do tipo procedimento, com o total do item já com a parte dele no desconto da venda. Quantidade maior que 1 soma na quantidade de procedimentos, mas o atendimento conta uma vez.
3. Se a venda não tem o procedimento do atendimento, ele ganha linha própria: com sessão de pacote usa a regra 4; sem ela, aparece como "Fora da venda" e valor zero.
4. Sessão de pacote: a parte da sessão no preço do pacote, com a conta que as comissões já usam. A venda do pacote em si não entra, para não contar duas vezes.
5. Sem venda ativa nem sessão: "Não cobrado", valor zero. São esses que formam **Atendidos e não cobrados**. Venda de total zero é "Cortesia" e não entra lá.
6. Cobrança mostra: Pago, Em aberto, Dispensado, Pacote, Cortesia, Fora da venda ou Não cobrado.
7. Profissional da linha: o do item; sem ele, o do atendimento; sem nenhum, "Sem profissional".
8. Produtos, exames e vendas sem atendimento não entram. A tela explica isso e que valor cobrado não é dinheiro recebido.
9. **Retornos a combinar:** previstos até 30 dias à frente ou vencidos. Saem da lista se o paciente já tem o mesmo procedimento agendado ou se o refez depois. O Início não faz esse corte hoje; os números podem diferir, e ele não muda nesta entrega.
10. Tudo em centavos inteiros com `Dinheiro`. A soma das linhas é igual ao total.

## Quem vê o quê [proposta]
| | Administrador | Recepção | Profissional |
|---|---|---|---|
| Atendimentos realizados | sim | sim | só os próprios, sem valor nem cobrança |
| Procedimentos mais feitos | sim | não | só os próprios, sem valor |
| Retornos a combinar | sim | sim | sim |
| Não cobrados, devedores | sim | sim | não |
| Produção por profissional | sim | não | não |
| Faltas | sim | sim | só as próprias |
| Não voltaram, aniversariantes, pacotes | sim | sim | não |
| Recebimentos | sim | não | não |
| Produtos e lotes | sim | não | só os próprios |

Sem o módulo financeiro no plano, somem os relatórios de dinheiro e as colunas de valor. As permissões valem na consulta e de novo ao baixar, não só na tela.

## Arquivos
- O arquivo traz o que está filtrado na tela, todas as páginas. Nome: `atendimentos-2026-12-01-a-2026-12-31.xlsx`.
- **CSV:** igual ao de Resultado (`;`, vírgula decimal, UTF-8 com BOM, proteção contra fórmula).
- **Excel:** `.xlsx`, com datas e valores como data e número de verdade, para somar e filtrar. Texto digitado é gravado como texto, nunca como fórmula.
- **PDF:** A4 com clínica, período, filtros, resumo, tabela, quem gerou e quando, e aviso de dados pessoais. Até 1.000 linhas; acima disso, a tela sugere o Excel.
- Opção **Só as iniciais dos pacientes**, desligada por padrão. Vale para os três formatos.
- Falha ao gerar o PDF: "Não foi possível gerar o PDF agora. Tente novamente." Nada se perde na tela.

## Registro de quem baixou [proposta]
Tabela `relatorios_baixados`: clínica, usuário, relatório, formato, período, quantidade de linhas, se foi com iniciais e `created_at`. Não guarda nomes de pacientes nem o texto da busca. Nesta entrega só grava; não há tela de consulta.

## Abordagens
- **Tela.** *Lista ao lado* **(escolhida pelo dono)**: troca rápida entre relatórios, com menos largura para a tabela. *Central de cartões*: melhor visão geral, um toque a mais para trocar.
- **Construção.** *Uma classe por relatório, com contrato comum* (colunas, linhas, resumo, permissão), que alimenta tela, CSV, Excel e PDF **(recomendada)**: os quatro sempre mostram o mesmo. *Uma página do Filament por relatório*: repetiria filtros e exportação 12 vezes. *Exportador próprio do Filament*: não gera PDF e trabalha em fila, com notificação, mais passos para o usuário.

## Para quem constrói
- `openspout` já vem com o Filament e grava o `.xlsx`; declarar no `composer.json` por ser uso direto. PDF pelo Gotenberg, com a lógica de `GeraPdf` reaproveitada fora de controller.
- Baixar por ação do Livewire, não por link com filtros no endereço. Montar as linhas antes de responder, como em `ExportaResultado`.
- As contas de desconto e de sessão estão privadas em `Comissoes`. Extrair para uma classe comum, usada pelos dois, sem mudar nenhum resultado de comissão.
- Modelo novo com `PertenceAConta` e migration com `Rls::proteger('relatorios_baixados')`.
- WhatsApp: usar o mecanismo de link que já existe em `Paciente` e as mensagens prontas.
- Carregar relações de uma vez (sem consulta por linha).
- Atualizar manual, notas da versão e versão.

## Como saber que está certo
- Testes para cada regra de valor (desconto, pacote, cortesia, venda cancelada, fora da venda, quantidade) e soma das linhas igual ao total.
- Testes de permissão por papel, na tela e ao baixar, e de plano sem financeiro.
- Isolamento entre clínicas, inclusive na tabela nova.
- Limite de dia no fuso local; atendimento às 23h30 do último dia do mês entra no mês certo.
- CSV, Excel e PDF com o mesmo número de linhas e total da tela; proteção contra fórmula.
- Testes de comissão existentes continuam passando.
- Conferência no navegador: computador, celular, claro e escuro.
