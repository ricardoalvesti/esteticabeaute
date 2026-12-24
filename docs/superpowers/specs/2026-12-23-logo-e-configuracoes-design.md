# Logo, rodapé dos PDFs e tela de Configurações (v0.31.0)

Aprovado em 23/12/2026. Mockup: `docs/mockups/mockups-v0.31-logo-configuracoes.html`.

## O que muda
- **Logo do sistema:** a flor da entrada, dentro do círculo, no topo, no portal, nas fichas e no ícone da aba. Em tamanho pequeno as pétalas têm mais contraste; na aba, há menos pétalas.
- **Cabeçalho de todos os PDFs:** logo da clínica antes do nome. Sem logo (ou com a opção padrão), entra a do sistema.
- **Rodapé em todas as folhas de todos os PDFs:** data, hora e usuário da impressão, aviso de dados pessoais, "Página X de Y" e o nome do sistema. A hora é a da geração do PDF.
- **Administração** tem só Equipe e Configurações. Configurações reúne logo, agenda, fichas, lembretes, formas de pagamento e configuração fiscal, com a lista ao lado.

## Fora
- O topo do sistema continua com a marca E&S. Excel e CSV não têm logo nem rodapé.

## Abordagens
1. **Telas atuais com uma lista em comum (escolhida).** Endereços, permissões e testes continuam iguais.
2. Uma página só com todos os formulários: mistura permissões diferentes e a tabela de formas de pagamento.

## Decisões
- A imagem (PNG ou JPG, até 2 MB) é refeita pelo servidor, reduzida para caber em 600 × 240 e guardada no disco privado `docs`. SVG é recusado, porque pode ter código.
- A logo entra no PDF como dado embutido: o conversor não busca nada na rede.
- O rodapé é do `ConversorPdf`, então nenhum PDF novo fica sem ele.
- Trocar para a logo padrão não apaga a imagem da clínica.
