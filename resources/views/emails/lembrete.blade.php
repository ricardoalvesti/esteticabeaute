<!doctype html>
<html lang="pt-BR">
<body style="margin:0;background:#f3f7f6;font-family:Arial,Helvetica,sans-serif;color:#26302d">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="padding:24px 12px">
    <tr><td align="center">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border-radius:16px;overflow:hidden">
            <tr><td style="background:#2a7c71;color:#ffffff;padding:18px 24px;font-size:18px;font-weight:bold">{{ $clinica }}</td></tr>
            <tr><td style="padding:24px;font-size:16px;line-height:1.6">{{ $mensagem }}</td></tr>
            <tr><td style="padding:0 24px 24px;font-size:12px;color:#6b7068">
                Você recebeu este aviso porque é paciente de {{ $clinica }}. Para não receber mais lembretes, responda este e-mail pedindo para parar.
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
