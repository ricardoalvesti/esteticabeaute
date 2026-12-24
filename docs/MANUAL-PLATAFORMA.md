# Manual do backoffice Harmonisys (equipe da plataforma)

Acesso em `/plataforma`, com login próprio (separado das clínicas). É aqui que a equipe Harmonisys cuida dos clientes do sistema.

## Primeiro acesso
O administrador é criado pelo seed com o e-mail `PLATAFORMA_EMAIL` e a senha `PLATAFORMA_SENHA_INICIAL` do `.env`. **Troque a senha** no menu do usuário (Perfil) logo no primeiro acesso.

## Painel de vendas (início)
Mostra clínicas **ativas**, em **teste**, **suspensas** e a **receita mensal recorrente (MRR)**, somando o preço mensal do plano das clínicas ativas.

## Clínicas
**Clientes → Clínicas**
1. **Nova clínica:** informe nome, e-mail, plano e situação. Na seção *Primeiro acesso da clínica* defina nome, e-mail e senha do administrador; a clínica e o administrador são criados juntos.
2. **Situações:** Teste, Ativa, Suspensa, Cancelada. Suspensa e Cancelada **bloqueiam o login** de toda a equipe da clínica, com aviso na tela de entrada. Nenhum dado é apagado.
3. **Suspender / Reativar:** ações de um toque na lista ou na edição (por exemplo, por inadimplência).

## Planos
**Comercial → Planos:** nome, preço mensal e limites de usuários e pacientes (vazio = ilimitado). Os planos iniciais (Essencial, Profissional, Clínica) têm valores ilustrativos; ajuste ao seu comercial.

**Inclui o financeiro** (desde a v0.21.0) liga ou desliga vendas e contas a receber para as clínicas do plano. Vem ligado; clínica sem plano tem acesso. Desligar esconde as telas, sem apagar dados.

Os limites **valem de verdade** (desde a v0.9.0):

- **Usuários:** conta só os usuários **ativos** da clínica. Ao chegar no limite, não dá para criar nem reativar usuário.
- **Pacientes:** conta os pacientes cadastrados (os excluídos liberam vaga). Ao chegar no limite, não dá para cadastrar mais, nem pelo cadastro rápido da agenda.
- **Sem plano ou limite vazio = ilimitado.** Clínicas em teste, sem plano, não têm restrição até você atribuir um plano.
- Mudar o plano ou os limites vale na hora. Os dados existentes nunca são apagados: quem já passou do novo limite continua com tudo, só não cadastra mais.
- A clínica vê o uso em *Pacientes* e *Equipe* (ex.: "Você usa 280 de 300 pacientes do plano Essencial") e recebe aviso claro ao bater no limite, com o convite para falar com o suporte.

> **Atenção:** cobrança automática ainda não existe.

## Página inicial e "Fale conosco"
**Comercial → Página inicial** (desde a v0.34.0): o WhatsApp que recebe quem toca em **Fale conosco** na página pública.

1. Digite o número com DDD e toque em **Salvar configuração**. Vale na hora.
2. Se quiser, mude a mensagem que já vem escrita. Em branco, volta ao texto padrão: "Olá! Gostaria de mais informações sobre o Harmonisys".
3. Use **Testar o WhatsApp** para conferir e **Ver a página** para abrir a página pública.

**Sem número, o botão não aparece na página.**

## Operação

Instalação em servidor, HTTPS, backup, restauração e e-mail estão em [PRODUCAO.md](PRODUCAO.md). Antes de abrir para clientes rode `php artisan es:producao:verificar`.

## Boas práticas
- Nunca compartilhe a senha do backoffice; crie administradores individuais.
- Antes de suspender, avise o cliente: a equipe dele perde o acesso imediatamente.
- Dados de pacientes pertencem às clínicas (LGPD): acesse-os apenas com autorização e necessidade de suporte.
