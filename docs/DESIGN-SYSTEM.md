# Design system — Harmonisys: Estética & Saúde

Objetivo: transmitir **cuidado, calma e confiança** (saúde) com um toque de **delicadeza e beleza** (estética), agradável para a equipe, que passa o dia no sistema, e para o paciente, que vê o resultado em telas e documentos.

Desde a v0.22.0 o visual é o layout **Véu** com as cores **Rosé gold**, escolhidos na rodada 2 dos mockups de novo visual.

## Paleta (Rosé gold)

| Papel | Token CSS | Claro | Escuro | Uso |
|---|---|---|---|---|
| Principal (**Grafite**) | `--es-pri` / `--es-onpri` | `#322d30` / `#ffeee7` | `#ecb7a2` / `#1d0f12` | Ação principal, aba ativa, foco |
| Destaque (**Cobre**) | `--es-acc` / `--es-onacc` | `#dca18a` / `#2b130b` | igual | Novo atendimento, contadores |
| Cobre como texto | `--es-cobre` | `#8c4a33` | `#ecb7a2` | Links em cartões, retornos atrasados |
| Profunda | `--es-side` / `--es-sideink` | `#242123` / `#f7e7e0` | `#2c282a` | Menu flutuante |
| Suave | `--es-soft` | `#eedcd4` | `#474446` | Selos, item ativo, realces |
| Fundo e cartão | `--es-bg`, `--es-card` | `#f3f0ef`, `#ffffff` | `#131111`, `#1b191a` | Base das telas |
| Texto e texto secundário | `--es-ink`, `--es-mut` | `#221f20`, `#564e4e` | `#f7e7e0`, `#d9cbc5` | Textos |

Regras de cor:
- **Nunca use texto branco sobre o cobre** nem o cobre `#dca18a` como texto em fundo claro: use `--es-onacc` e `--es-cobre`.
- Sobre a cor principal use sempre `--es-onpri` (classe `es-sobre-pri` nas views), porque no escuro ela vira cobre claro.
- Estados continuam com significado próprio: verde (realizado, WhatsApp, confirmado), amarelo (pendente), vermelho (faltou, excluir). As cores das unidades no mapa de aplicação são clínicas e não seguem a paleta.
- Contraste mínimo: 4,5:1 em textos e 3:1 em títulos grandes.

## Layout Véu
- **Fundo de luz:** três manchas suaves de cobre e rosado, fixas atrás de tudo (`--es-luz`).
- **Cartões translúcidos** (`--es-vidro`), sem sombra. Não use `backdrop-filter` neles: atrapalha os menus que abrem por cima.
- **Menu flutuante** embaixo no computador (a partir de 1024 px); no celular, barra inferior com **+** no centro e menu ☰ com todas as telas.
- **Entrada:** na clínica, a lente leva a flor da logo em pétalas translúcidas (`hooks/login-hero.blade.php`, classe `es-flor`), com o formulário em um cartão translúcido ao lado; no celular ela fica acima do cartão. No backoffice, só o cartão no centro. Sem foto de pessoa. A flor **desabrocha** em cerca de 2 segundos ao abrir a tela e depois respira devagar, só com CSS (`es-petala`); com "reduzir movimento" no aparelho, aparece já aberta. A animação nunca atrasa o formulário.
- **Página inicial pública** (`resources/views/site`): é o único lugar com foto de pessoa. O rosto recortado termina na linha de baixo da faixa, com a flor aberta atrás. Só tema claro; com "reduzir movimento" a flor já aparece aberta.
- **Foto em lente:** o próximo paciente em um círculo grande, com anel claro.

## Tipografia
**Figtree**: títulos em peso 500 com entrelinha justa, corpo em 400, botões e selos em 600. As telas do paciente não carregam fontes de fora, por privacidade, e usam a fonte do aparelho.

## Forma e espaço
- Cartões com cantos de 30 px (`--es-radius-lg`); campos com 16 px; botões, abas, buscas e selos em pílula.
- Ícones de contorno (Heroicons), com texto nas ações principais.
- Tema **claro e escuro**; o escuro descansa a vista na clínica à noite. O termo de consentimento é sempre claro, por causa da assinatura.

## Usabilidade (regras do projeto)
1. **Poucos toques:** a tarefa mais comum de cada tela fica a um toque (atalhos no Início, *Atender* na lista de pacientes, *Realizado* na agenda).
2. **Só o necessário:** paciente exige nome (e WhatsApp para contato); o resto é opcional e pode ser completado depois.
3. **Criar sem sair:** paciente novo dentro do formulário de atendimento.
4. **Padrões inteligentes:** data e hora na próxima hora cheia, profissional = usuário logado, aba **Hoje** aberta por padrão.
5. **Toque primeiro:** alvos de 44 px ou mais em telas de toque; barra inferior no celular com **+** central para novo atendimento.
6. **Linguagem simples:** sem jargão; mensagens de erro dizem o que fazer.
7. **Busca em todo lugar:** campo na lista e busca global (Ctrl/⌘ + K).
8. **Estado visível:** situações com selo colorido (agendado, realizado, faltou, cancelado).

## Telas do paciente
Textos grandes e curtos, um objetivo por tela, botão principal único em Grafite, confirmações calorosas, nunca expor dados de outros pacientes, linguagem acolhedora (sem alarmismo ao falar de exames ou sintomas).

## Onde está no código
- Tokens e estilos: `resources/css/filament/theme.css`.
- Paletas do Filament (`primary`, `accent`, `gray`): `app/Support/Paleta.php`, usadas pelos dois painéis.
- Menu flutuante: `resources/views/filament/hooks/menu-flutuante.blade.php` (sai da navegação do painel, com as permissões). Barra do celular: `navegacao-movel.blade.php`.
- Telas do paciente: `resources/views/portal/layout.blade.php` e `resources/views/fichas/layout.blade.php`.
- PDFs e e-mail: `resources/views/pdf/` e `resources/views/emails/` (cores fixas). Nome: `resources/views/partials/nome-harmonisys.blade.php`, em desenho (letra Quicksand, "sys" em `--es-cobre`); não escreva o nome da marca com fonte. Slogan: "Estética & Saúde". No e-mail, `public/img/marca-email.png`. Logotipo: `public/img/logo.svg` (flor em círculo, com aro claro na classe `es-marca-flor`); aba do navegador: `public/img/favicon.svg`, com menos pétalas; celular: `public/img/icone-180.png`.
