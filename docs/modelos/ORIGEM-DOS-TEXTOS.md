# Origem dos textos e das fichas (registro interno)

**Documento interno.** Não é exibido em nenhuma tela, PDF ou ajuda do sistema.

## Fonte
- Arquivo: `Ficha_Anamnese 03-12-2026 10.25.pdf` (nesta pasta), 4 páginas digitalizadas.
- São impressos do fabricante **Rennova**:
  - pág. 1: termo de consentimento de ácido hialurônico e toxina botulínica A;
  - pág. 2: plano de tratamento de toxina botulínica A e de ácido hialurônico;
  - pág. 3: plano de tratamento de bioestimulador (produtos Rennova Diamond Intense, Rennova Elleva e Rennova Elleva 150);
  - pág. 4: termo de consentimento de PLLA / hidroxiapatita de cálcio.
- Autorização de uso: o responsável pelo produto E&S informou em 03/12/2026 que os textos podem ser utilizados, com remoção dos dados do fabricante e da marca. Revisão jurídica ainda recomendada.

## O que foi alterado em `textos/`
| Alteração | Motivo |
|---|---|
| Removidas a marca, o fabricante, os nomes de produtos e os logotipos; as fotos de rostos não são usadas | Pedido do responsável |
| Autorização de imagem virou aceite separado e opcional, citando "o profissional de saúde e a clínica" no lugar do titular da marca | LGPD: consentimento específico |
| A frase sobre Ministério e secretarias de saúde ficou no termo do paciente | Trata de informações, não de imagem |
| Frase sobre mostrar seringa, lote e validade só entra quando lote e validade foram informados antes da assinatura (`produto.md`) | O paciente não pode confirmar o que ainda não foi mostrado |
| Removida do termo do profissional a autorização da imagem do profissional para o titular da marca | Só fazia sentido para o fabricante |
| Termo do profissional usa `{procedimento}` (o impresso do bioestimulador dizia "ácido hialurônico") | Correção |
| "ROXINA" → "TOXINA"; "áciso" → "ácido"; "adeuuado" → "adequado"; "drávidas" → "grávidas"; "alergias conhecida" → "alergia conhecida"; "muitos raros" → "muito raros" | Digitação |
| "conforme orientado pelo médico" → "conforme orientado pelo profissional de saúde" | A aplicação nem sempre é feita por médico |
| "angioderma" → "angioedema"; "caso as reações permanecerem" → "caso as reações permaneçam" | Correção |
| A declaração "não ter ocultado informações" foi incluída nos termos de toxina e bioestimulador | Nas três fichas o paciente preenche a anamnese |

A transcrição foi feita a partir das imagens: **conferir contra o PDF antes de liberar a clientes**.

## Fotos dos rostos (v0.12.0)
`public/img/mapa/rosto-f.jpg` e `rosto-m.jpg` foram recortadas da página 2 do PDF acima (impresso do fabricante), a pedido do responsável pelo produto, por terem melhor qualidade que as de `imagens/`. **O direito de uso das fotografias (fabricante e pessoas retratadas) ainda não foi confirmado.** Para trocar, basta substituir os dois arquivos (400 × 524, rosto de frente).

## Rostos novos (v0.17.0)
`public/img/mapa/rosto-ilustrado-f.jpg` e `rosto-ilustrado-m.jpg` (800 × 1048) foram criados por programa para este sistema: não vêm de fotografia nem retratam pessoa real. Olhos, nariz, boca e queixo ficam nas mesmas posições das fotos originais, então as zonas de `RostoAnatomico` valem para os dois. Os arquivos em alta (1600 × 2096) estão em `docs/modelos/imagens/`.
