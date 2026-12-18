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

## Rostos do mapa (v0.18.2)
`public/img/mapa/rosto-f.jpg` e `rosto-m.jpg` (880 × 1152) são imagens criadas por computador para este sistema, em duas etapas: uma ilustração 3D feita por programa próprio e, sobre ela, uma transformação em fotografia com o modelo **RealVisXL V5.0** (licença OpenRAIL++, que permite uso comercial), rodando no próprio computador com o ComfyUI. Não partem de fotografia nem retratam pessoa real. Olhos, nariz, boca e queixo ficam onde as zonas de `RostoAnatomico` esperam, e as 16 regiões foram conferidas sobre as duas imagens. As matrizes em alta resolução estão em `docs/modelos/imagens/rosto-foto-feminino.png` e `rosto-foto-masculino.png`.

Elas substituem as fotos recortadas do impresso do fabricante (v0.12.0), cujo direito de uso nunca foi confirmado e que continuam no histórico do Git. Para trocar, basta substituir os dois arquivos mantendo a proporção 200 × 262.
