# Mapa de aplicação opcional na ficha (v0.20.0)

Aprovado em 21/12/2026 sobre o mockup `docs/mockups/mockups-v0.20-mapa-opcional.html`.

## Intenção
A clínica escolhe se a ficha de anamnese tem ou não o mapa de aplicação, e o profissional pode adicioná-lo durante o atendimento.

## Abordagens
- **Escolhida:** chave no modelo (`ficha_modelos.usa_mapa`) e ajuste por ficha (`fichas.usa_mapa`, `fichas.mapa_unidade`). O retrato do modelo na ficha e o termo assinado não mudam.
- Alterar o `copia_modelo` da ficha: descartada, é travado depois da assinatura.
- Criar uma forma "plano sem mapa" no modelo: descartada, não resolve a adição durante a ficha.

## Regras
- Chave ligada por padrão; fichas e modelos existentes não mudam.
- Sem mapa: ficam data, produto, lote, validade, observações, fotos e etiquetas. Sem rosto, desenho nem tabela por região, na tela e no PDF.
- Profissional ou administrador adiciona o mapa na ficha aberta ou na aplicação, em rascunho ou assinada.
- Modelo "Sem plano": ao adicionar, escolhe U ou mL; a ficha passa a pedir a aplicação.
- Remover o mapa: só sem pontos nem desenho; em modelo "Sem plano", só sem aplicação salva.
