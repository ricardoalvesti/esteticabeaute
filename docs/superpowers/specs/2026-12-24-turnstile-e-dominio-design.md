# Verificação da Cloudflare no acesso e domínio próprio (0.35.0)

## Intenção
Trocar o endereço `esteticabeaute.duckdns.org` por `dev.harmonisys.com.br` e barrar robôs nas telas de acesso, com o Cloudflare Turnstile.

## Abordagens
- **A, caixa sempre visível (escolhida):** mostra que há proteção; ocupa 65px a mais.
- **B, só quando precisar:** tela igual à anterior; descartada.

Mockup aprovado: `docs/mockups/mockups-v0.35-login-captcha.html`.

## Decisões
- Telas: entrada da clínica, entrada da plataforma e "Esqueci minha senha". O portal do paciente fica de fora.
- Resposta conferida no servidor (`siteverify`). Sem `TURNSTILE_SITE_KEY` e `TURNSTILE_SECRET_KEY`, fica desligado.
- Serviço da Cloudflare fora do ar (rede, tempo esgotado ou erro 5xx): deixa passar e registra no log; o limite de tentativas continua.
- Resposta que a Cloudflare recusa, ou vazia: bloqueia.
- Cada resposta vale uma vez: a caixa é renovada após cada tentativa.
- Nginx do servidor repassa o IP real (`CF-Connecting-IP`), só aceito vindo das faixas da Cloudflare.
- O endereço duckdns redireciona (301) para o novo, mantendo o caminho, para os links do portal já enviados.

## Fora do escopo
`harmonisys.com.br` sem `dev`, CSP, outras proteções da Cloudflare.
