# Melhorias de fichas, pacientes e produtos — desenho

Data: 03/12/2026 · Situação: aprovado em 03/12/2026; entrega 1 implementada

## Intenção
Aproximar a ficha de anamnese do uso real na clínica: identificar corretamente quem assina, mostrar idade e sexo do paciente, permitir organizar fichas, configurar o plano de tratamento no modelo, controlar produtos e guardar fotos.

## Objetivos
Os 11 pedidos de 03/12/2026, em três entregas independentes, cada uma utilizável sozinha.

## Fora do escopo
- Responsável técnico único da clínica assinando por todos (o documento é do profissional que assina).
- Misturar U e mL na mesma ficha ou converter doses entre unidades.
- Estoque, preço ou baixa de produtos.
- Restaurar ou apagar definitivamente fichas excluídas.
- Fotos da ficha no portal do paciente.
- Mudar perguntas da anamnese conforme o sexo.

## O que seria um fracasso
- Alterar o conteúdo, o PDF ou o código de verificação de ficha já assinada.
- Perder um registro de consentimento ou de aplicação.
- Mover pontos de mapas já salvos.

## Restrições
- Regras do `CLAUDE.md`: `PertenceAConta`; RLS em toda tabela nova; manual e notas da versão a cada entrega; português simples; toque ≥ 44px; dados fictícios.
- Mapas salvos mantêm o próprio `sexo` e `desenho`.
- Fichas guardam cópia do modelo: configurações novas valem para fichas criadas depois. Ficha antiga sem a configuração se comporta como hoje.

## Caminhos considerados
| Tema | Escolhido | Descartado |
|---|---|---|
| Excluir ficha | Exclusão lógica, com filtro para ver depois | Apagar de vez: perde a prova de consentimento |
| Unidade | Duas opções fixas (U, mL), uma por ficha | Cadastro de unidades: o mapa depende de regras próprias de cada uma. Mistura por região: muito maior |
| Rosto no modelo | Pontos pré-marcados, um mapa por sexo, opcional | Só escolher o rosto: não pré-parametriza nada |
| Ordem | Três entregas | Uma só: demora a chegar e é difícil de testar |

---

## Entrega 1 — v0.15.0

### Documento do profissional que assina
- Usa o **conselho** e o **nº de inscrição** já existentes na Equipe; acrescenta **CPF (opcional)**, validado por `CpfValido`.
- Aparece sob o nome nas assinaturas dos PDFs de ficha, mapa, solicitação de exames e indicação de suplementação. Campo vazio não imprime rótulo.
- Na finalização da ficha, o CPF é copiado para a ficha, como já se faz com nome e conselho. Ficha já finalizada não ganha CPF.
- Os outros três PDFs usam o cadastro atual do profissional.

### Sexo do paciente
- Campo **Sexo** (Feminino / Masculino) no cadastro, em botões, não obrigatório (pacientes antigos ficam sem).
- Com sexo informado, mapa novo (ficha ou avulso) usa o rosto correspondente e os botões Feminino/Masculino não aparecem. Sem sexo, a escolha continua manual.
- Mapa já salvo mantém o rosto com que foi marcado, e nele os botões continuam disponíveis para correção.
- PDF em branco da ficha mostra só o rosto do sexo informado; sem sexo, os dois.

### Idade
- No cadastro, calculada ao escolher a data de nascimento; também na aba Dados, nas telas de anamnese, ficha, aplicação e termo, e no PDF do mapa.
- Em documentos, é a idade na data do documento: assinatura da ficha, data da aplicação no mapa, data de emissão em exames e suplementação. Sem assinatura, a de hoje.

### Excluir fichas
- Ação **Excluir** na lista e na ficha, só para **Rascunho** e **Revogada**, com confirmação.
- Rascunho: quem pode atender. Revogada: profissional ou administrador.
- Nada é apagado: a ficha some das telas e da aba do paciente. Um filtro **Excluídas** na lista permite abrir (somente leitura) e gerar o PDF, que sai com a faixa "FICHA EXCLUÍDA".
- Registra quem excluiu e quando (log de atividades).
- Mapas de aplicação ligados continuam existindo.
- Excluir o rascunho criado por "Corrigir (nova versão)" não reativa a ficha anterior, que segue "Substituída". A confirmação avisa.

### Foto no iPhone e iPad
- Sintoma: a prévia da câmera não aparece; a foto só é vista depois de capturar.
- Não reproduzido no computador (Chromium, câmera simulada): a prévia aparece.
- Causa provável: o componente depende só de `autoplay`, e o Safari do iOS pode não iniciar um vídeo ligado à câmera depois do pedido de permissão.
- Correção: definir `muted` e `playsInline` por código e chamar `play()` depois de ligar a câmera; se o aparelho recusar, mostrar o botão "Toque para ver a câmera". Capturar fica desabilitado até haver imagem.
- **Só se confirma em um iPhone/iPad real**, por HTTPS. A entrega não é dada como resolvida antes desse teste.

---

## Entrega 2 — v0.16.0

### Marcas e produtos
- **Marcas:** nome (único na clínica) e ativo.
- **Produtos:** descrição, marca (opcional, com criação na própria tela), unidade (U ou mL) e ativo.
- Menu Cadastros, para administrador e profissional. Não se exclui, só se desativa.
- Os textos de "Produtos usados" dos modelos atuais viram produtos (sem marca, com a unidade do modelo).

### Unidade e produtos no modelo de ficha
- "Como registrar a aplicação": **Por região**, **Sessões** ou **Sem plano**. Em "Por região", campo **Unidade de aplicação** (U ou mL). Modelos "Unidades" viram U; "Volume", mL.
- Em U aparecem frasco e volume de reconstituição; em mL, a coluna "Plano de aplicação". Sessões continuam contando frascos.
- "Produtos usados" passa a escolher do cadastro, filtrando pela unidade. A ficha guarda os nomes como texto, e o campo Produto da ficha continua aceitando digitação livre.

### Rastreio do produto
- No modelo: **Pedir rastreio do produto (etiquetas)**, ligado por padrão.
- Na ficha: a mesma chave, para ligar ou desligar naquele paciente. Desligado, o grupo não aparece na tela nem no PDF; o que já foi digitado fica guardado.
- No mapa avulso a chave vem ligada.
- Correção junto: o PDF da ficha passa a imprimir etiquetas e permitir foto delas também em fichas em U (hoje só em mL).

### mL no mapa avulso
- Seletor **U / mL**. Trocar com pontos marcados pede confirmação, mantém as posições e zera as quantidades (inclusive as linhas livres).
- "Repetir último mapa" passa a valer para as duas unidades.

---

## Entrega 3 — v0.17.0

### Rosto no modelo
- Nova aba **Rosto** (planos por região e sessões): mapa feminino e masculino, com botão para copiar de um para o outro.
- **Marcar é opcional.** Modelo sem pontos se comporta como hoje.
- Os pontos vão na cópia do modelo. Na primeira abertura da aplicação (e de cada sessão), a ficha vem com os pontos do sexo do paciente e o aviso "Sugestão do modelo — confira antes de salvar". O profissional edita, remove ou limpa tudo.
- Nada conta como aplicado, nem sai no PDF, antes de salvar.

### Fotos na ficha
- Várias fotos por ficha (até 20), pela câmera ou por arquivo, marcadas como **Antes**, **Depois** ou **Outra**, com data.
- Podem ser anexadas em rascunho, assinada e finalizada. Não em revogada, substituída ou excluída.
- Podem ser removidas até a ficha ser finalizada.
- Cada foto tem a opção **Incluir no PDF**, desligada por padrão.
- A autorização de uso de imagem do termo aparece junto das fotos.
- Quem pode: quem pode atender fichas.
- Armazenamento privado, por rota autenticada; a imagem é regravada (lado maior até 1600px), sem metadados.
- Não entram no código de verificação da assinatura.
- Tabela nova com `conta_id`, protegida por RLS.

---

## Verificação
- Testes Pest para cada regra acima, incluindo isolamento entre clínicas nas tabelas novas e imutabilidade de fichas assinadas.
- Conferência no navegador, em largura de celular e tablet.
- Teste manual do usuário em iPhone/iPad para a câmera.

## Decisões deixadas para a implementação
Nomes de colunas e classes, disposição fina das telas e como ajustar a posição dos pontos ao copiar entre os rostos.
