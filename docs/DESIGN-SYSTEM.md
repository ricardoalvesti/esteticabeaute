# Design system — E&S Estética e Saúde

Objetivo: transmitir **cuidado, calma e confiança** (saúde) com um toque de **delicadeza e beleza** (estética), agradável para a equipe, que passa o dia no sistema, e para o paciente, que vê o resultado em telas e documentos.

## Paleta

| Papel | Nome | Cor | Uso |
|---|---|---|---|
| Primária | **Sálvia** | `#2a7c71` | Ações principais, menu ativo, links, foco |
| Destaque | **Rosé** | `#c13d5c` | Novo atendimento (botão **+**), retornos e avisos de cuidado |
| Neutra | **Areia** | `#6b7068` | Textos secundários, bordas, fundos |
| Estados | tons do Filament | — | Realizado, pendente, cancelar/excluir, informação |

Sálvia remete a saúde e natureza sem o "azul de hospital". Rosé traz o lado estético sem ser infantil. Ambas mantêm contraste legível em fundo claro e escuro. No Filament a cor extra é registrada como `accent`.

## Tipografia
**Plus Jakarta Sans**: geométrica, amigável e muito legível em telas pequenas. Títulos em semibold, corpo em regular, números de destaque em bold.

## Forma e espaço
- Cartões com cantos arredondados (cerca de 1,4 rem) e sombras suaves; bastante espaço em branco.
- Ícones de contorno (Heroicons), com texto nas ações principais.
- Tema **claro e escuro**; o escuro descansa a vista na clínica à noite.

## Usabilidade (regras do projeto)
1. **Poucos toques:** a tarefa mais comum de cada tela fica a um toque (atalhos no Início, *Atender* na lista de pacientes, *Realizado* na agenda).
2. **Só o necessário:** paciente exige nome (e WhatsApp para contato); o resto é opcional e pode ser completado depois.
3. **Criar sem sair:** paciente novo dentro do formulário de atendimento.
4. **Padrões inteligentes:** data e hora na próxima hora cheia, profissional = usuário logado, aba **Hoje** aberta por padrão.
5. **Toque primeiro:** alvos de 44 px ou mais em telas de toque; barra inferior no celular com **+** central para novo atendimento.
6. **Linguagem simples:** sem jargão; mensagens de erro dizem o que fazer.
7. **Busca em todo lugar:** campo na lista e busca global (Ctrl/⌘ + K).
8. **Estado visível:** situações com selo colorido (agendado, realizado, faltou, cancelado).

## Diretrizes para telas do paciente (futuras)
Textos grandes e curtos, um objetivo por tela, botão principal único em Sálvia, confirmações calorosas, nunca expor dados de outros pacientes, linguagem acolhedora (sem alarmismo ao falar de exames ou sintomas).

## Onde está no código
Tokens e estilos em `resources/css/filament/theme.css`; cores e fonte em `app/Providers/Filament/*PanelProvider.php`; logotipo em `public/img/logo.svg`; barra inferior móvel em `resources/views/filament/hooks/navegacao-movel.blade.php`.
