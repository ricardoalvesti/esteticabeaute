<?php

namespace App\Http\Controllers;

use App\Domain\Lembretes\Models\Lembrete;
use Illuminate\Http\RedirectResponse;

class LembretesController extends Controller
{
    /** Um toque: marca o lembrete de WhatsApp como enviado e abre a conversa com a mensagem pronta. */
    public function whatsapp(int $id): RedirectResponse
    {
        $lembrete = Lembrete::with('paciente')->where('canal', Lembrete::CANAL_WHATSAPP)->findOrFail($id);
        $link = $lembrete->linkWhatsapp();

        abort_if($link === null, 404, 'Paciente sem telefone.');

        if ($lembrete->status !== Lembrete::ENVIADO) {
            $lembrete->marcarEnviado();
        }

        return redirect()->away($link);
    }
}
