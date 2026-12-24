<!doctype html>
<html lang="pt-BR">
<body style="margin:0;background:#f8f2ef;font-family:Arial,Helvetica,sans-serif;color:#221f20">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="padding:24px 12px">
    <tr><td align="center">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border-radius:16px;overflow:hidden">
            <tr><td style="padding:22px 24px 14px;border-bottom:1px solid #ddd5d2;font-size:14px;color:#564e4e">
                <img src="{{ rtrim(config('app.url'), '/') }}/img/marca-email.png" alt="Harmonisys" width="220" height="44" style="display:block;border:0;font-size:22px;font-weight:bold;color:#221f20">
                Estética &amp; Saúde
            </td></tr>
            <tr><td style="padding:24px 24px 8px;font-size:16px;line-height:1.6">Recebemos um pedido para criar uma nova senha para o seu acesso. Toque no botão para continuar:</td></tr>
            <tr><td style="padding:8px 24px 16px">
                <a href="{{ $url }}" style="display:inline-block;background:#322d30;color:#ffeee7;text-decoration:none;font-size:16px;font-weight:bold;padding:14px 28px;border-radius:26px">Criar nova senha</a>
            </td></tr>
            <tr><td style="padding:0 24px 24px;font-size:14px;line-height:1.6;color:#564e4e">
                O link vale por {{ $minutos }} minutos e só funciona uma vez. Se você não fez este pedido, ignore este e-mail: sua senha continua a mesma.
            </td></tr>
            <tr><td style="padding:0 24px 24px;font-size:12px;line-height:1.5;color:#625a5a;word-break:break-all">
                Se o botão não abrir, copie este endereço no navegador:<br>{{ $url }}
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
