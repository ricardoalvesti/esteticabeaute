# Fichas de anamnese e termo de consentimento — planejamento (v0.11.0)

**Situação:** aprovado em 03/12/2026 · **Mockups:** [mockups-v0.11-fichas.html](../../mockups/mockups-v0.11-fichas.html)

## 0. Decisões da aprovação (valem sobre o restante)
- Abordagem **B** (modelos com blocos) e assinatura **no aparelho da clínica**.
- Textos dos termos **podem ser usados**, sem dados do fabricante e marca; a origem fica registrada só internamente em `docs/modelos/ORIGEM-DOS-TEXTOS.md`. Textos limpos em `docs/modelos/textos/`.
- Perguntas de saúde da seção 5 **aprovadas**.
- Recepção preencher e colher assinatura é **opcional por clínica**. Escolha minha: vem **desligado**; desligado, a recepção não vê as fichas.

## 1. O que se quer e por quê

Fichas de anamnese preenchidas conforme o procedimento realizado, com seção de termo de consentimento para o paciente aceitar. Começa com três: **Bioestimulador**, **Ácido hialurônico** e **Toxina botulínica**. Hoje isso é feito em papel (modelos em `docs/modelos/`).

## 2. O que há nos modelos em papel (4 páginas)

| Ficha | Plano de tratamento | Termo |
|---|---|---|
| Toxina botulínica A | Rosto + unidades por músculo (Frontal, Corrugador, Prócero, Orbicular dos olhos, Nariz, Orbicular da boca, Mentoniano, Outras) + total; data de aplicação, validade, volume de reconstituição, lote | Paciente, revogação, profissional |
| Ácido hialurônico | Rosto + produto; região, volume aplicado, plano de aplicação; 4 espaços para etiqueta | Mesma folha da toxina |
| Bioestimulador (PLLA / CaHA) | Produto (3 opções); 3 sessões com região, nº de frascos/seringas, data, lote, validade | Paciente (marca PLLA ou CaHA), revogação, profissional |

**Atenção:** os modelos **não têm perguntas de saúde** (a anamnese em si). A proposta da seção 5 foi montada a partir das contraindicações escritas nos próprios termos e **precisa da sua validação**.

### Pontos a corrigir no texto em papel
- O termo do profissional do **bioestimulador** fala em "procedimento com ácido hialurônico".
- Erros de digitação: "ROXINA BOTULINICA", "áciso acetilsalicílico", "adeuuado".
- A **autorização de uso de imagem para a marca** está misturada ao consentimento do procedimento. Proposta: aceite **separado e opcional** (a LGPD pede consentimento específico).
- Os textos são do fabricante e citam a marca. Antes de entrarem no sistema, confirme que podem ser usados e peça revisão jurídica.

## 3. O que o sistema já tem e será aproveitado

- **Mapa de aplicação** (`mapas_aplicacao`, `RostoAnatomico`): rosto em três vistas, pontos, produto, lote, validade, diluição, etiquetas e PDF. Cobre boa parte do plano de tratamento.
- Ficha do paciente com abas; cadastro com alergias, medicamentos e data de nascimento.
- Procedimentos por clínica, atendimentos, PDF (Gotenberg), arquivos em disco privado, isolamento por clínica (RLS).

## 4. Abordagens

| | Como é | Ganha | Perde |
|---|---|---|---|
| A. Três fichas fixas | Cada ficha programada no código | Mais rápido | Ficha nova ou troca de texto exige desenvolvedor |
| **B. Modelos com blocos (recomendada)** | Cada modelo junta blocos prontos: perguntas, plano de tratamento (unidades, volume ou sessões), produto/rastreio, termo. A clínica edita perguntas, produtos e textos | Ficha nova sem programar; o rosto e a rastreabilidade continuam sob medida | Um pouco mais de trabalho que a A |
| C. Construtor livre de formulários | A clínica monta qualquer campo | Flexibilidade total | Muito maior, difícil no celular, e o plano de tratamento não cabe bem |

## 5. Perguntas de saúde propostas

Respostas Sim / Não / Não sei, com campo de detalhe quando "Sim". ⚠ = gera **alerta** ao profissional (avisa, nunca bloqueia).

**Comuns às três:** gestante ou amamentando ⚠ · menor de 18 anos (calculado pela data de nascimento) ⚠ · doença autoimune ou reumática ⚠ · usa anticoagulante, AAS/aspirina, vitamina E acima de 400 mg/dia ou Ginkgo biloba ⚠ · alergias (vem preenchido do cadastro) · medicamentos em uso (vem preenchido) · doenças em tratamento · cirurgias anteriores · já fez este procedimento? quando e com qual produto? · teve reação ⚠ · infecção ou lesão na área ⚠ · fuma · exposição frequente ao sol · queixa principal e expectativa.

**Toxina botulínica:** doença neuromuscular ⚠ · antibiótico aminoglicosídeo em uso ⚠.

**Ácido hialurônico:** alergia a ácido hialurônico ⚠ · alergia a anestésico local ⚠.

**Bioestimulador:** alergia a PLLA ou hidroxiapatita de cálcio ⚠ · tendência a queloide ou cicatriz hipertrófica ⚠ · doença autoinflamatória ⚠.

## 6. Como funciona

1. **Nova ficha** pela ficha do paciente (aba *Fichas*) ou pelo atendimento. O procedimento do atendimento já sugere o modelo.
2. **Anamnese:** perguntas em botões grandes; dá para preencher no tablet junto com o paciente. Salva rascunho sozinho.
3. **Termo e assinatura:** o sistema entrega a tela ao paciente; ele lê, marca os aceites e assina com o dedo. Autorização de imagem é opcional e separada.
4. **Plano de tratamento:** o profissional registra a aplicação (permitido depois da assinatura do paciente).
5. **Finalizar:** o profissional assina a declaração (com nº do conselho). Gera PDF.

### Situações
`Rascunho` → `Assinada pelo paciente` → `Finalizada`. A qualquer momento antes do procedimento: `Revogada` (nada é apagado; grava data, assinatura e motivo). Revogada não aceita registro de aplicação.

### Regras de segurança
- Ao assinar, respostas e termo ficam **travados**. Corrigir = nova versão, que pede nova assinatura.
- Guarda-se a **cópia exata do texto** aceito, a assinatura, data e hora, usuário que conduziu, IP, aparelho e um código de verificação (hash). Mudar o modelo não altera fichas antigas.
- A assinatura na tela é uma assinatura eletrônica simples (não é certificado digital ICP-Brasil). Validar com o jurídico se atende à clínica.
- Dados de saúde: fichas e assinaturas isoladas por clínica, em disco privado, com registro no log de atividades (sem copiar respostas para o log).
- **Perfis (proposta):** recepção cria a ficha, preenche a anamnese e colhe a assinatura; só profissional e administrador registram a aplicação e finalizam.

## 7. Plano de tratamento por tipo

| Tipo | Registro | Aproveitamento |
|---|---|---|
| Unidades (toxina) | Toque no rosto; tabela por músculo com a lista do papel + "Outras"; total; diluição, lote, validade | Mapa de aplicação atual, com a lista de músculos vinda do modelo |
| Volume (ácido hialurônico) | Região, volume (mL), plano de aplicação, agulha/cânula; produto; até 4 etiquetas (foto ou lote + validade) | Mapa com unidade em mL |
| Sessões (bioestimulador) | Produto; sessões (começa com 3, dá para somar): região, nº de frascos/seringas, data, lote, validade, rosto | Um mapa por sessão |

## 8. Dados (para o desenvolvimento)

- `ficha_modelos` (`conta_id`, nome, `tipo_plano` unidades|volume|sessoes|nenhum, perguntas, regioes, produtos, termo_paciente, termo_imagem, termo_profissional, versao, ativo).
- `fichas` (`conta_id`, paciente_id, atendimento_id, ficha_modelo_id, profissional_id, status, copia_modelo, respostas, alertas, aceites, assinaturas, assinada_em, hash, ip, aparelho, revogada_em, revogacao_motivo, finalizada_em, versao_anterior_id).
- `mapas_aplicacao`: + `ficha_id`, `unidade` (U|mL|frasco), `sessao`; "plano de aplicação" por região no `rastreio`; limite de etiquetas de 3 para 4.
- `procedimentos.ficha_modelo_id` (sugestão automática). `users`: conselho e número de inscrição.
- Tabelas novas com `PertenceAConta` + `Rls::proteger`; depois `es:banco:preparar`.
- Os três modelos são criados para clínicas novas e existentes.

## 9. Etapas de entrega

| Etapa | Entrega | Pronto quando |
|---|---|---|
| 1 | Modelos (3 prontos), nova ficha, anamnese com alertas, aba *Fichas* | Preencher uma ficha de cada tipo; isolamento entre clínicas testado |
| 2 | Termo, assinatura na tela, travamento, revogação | Ficha assinada não muda; revogação registrada |
| 3 | Plano de tratamento (U, mL, sessões) ligado ao mapa, etiquetas, assinatura do profissional | Os três planos do papel reproduzidos |
| 4 | PDF completo e tela *Modelos de ficha* (editar perguntas, produtos e textos) | PDF confere com o papel; clínica altera um texto sem afetar fichas antigas |
| 5 (depois) | Paciente preencher e assinar pelo link do portal | Muda a regra atual do portal de não mostrar dados de saúde; planejar à parte |

Em cada etapa: testes Pest, `manual-do-usuario.md` e `notas-da-versao.md`.

## 10. Fora do escopo agora
Certificado digital ICP-Brasil, controle de estoque por lote, leitura automática da etiqueta, construtor livre de formulários.

## 11. Para você decidir
1. Abordagem **B** (recomendada)?
2. Assinatura nesta versão **no aparelho da clínica** (portal fica para depois)?
3. Textos dos termos: usar os seus (corrigidos, imagem em aceite separado)? Eles podem ser usados no sistema?
4. As perguntas de saúde da seção 5 estão certas? Falta alguma?

## 12. Escolhas minhas (corrija se quiser)
Alerta nunca bloqueia · papel continua possível (imprimir o PDF em branco ou preenchido) · uma ficha por procedimento, e no mesmo dia dá para assinar várias em sequência · rosto desenhado pelo próprio E&S, sem fotos nem logotipos dos modelos.
