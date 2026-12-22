<?php

namespace App\Http\Controllers;

use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Domain\Fiscal\Models\NotaFiscal;
use App\Http\Controllers\Concerns\GeraPdf;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class NotasController
{
    use GeraPdf;

    public function pdf(int $id): Response
    {
        $nota = $this->nota($id);

        return $this->pdfDe(
            view('pdf.nota-simulada', ['nota' => $nota])->render(),
            $nota->tipo->value.'-'.$nota->numero.'.pdf',
        );
    }

    public function xml(int $id): Response
    {
        $nota = $this->nota($id);
        abort_unless($nota->xml_path && Storage::disk('docs')->exists($nota->xml_path), 404);

        return Storage::disk('docs')->download($nota->xml_path, $nota->tipo->value.'-'.$nota->numero.'.xml', ['Content-Type' => 'application/xml']);
    }

    private function nota(int $id): NotaFiscal
    {
        abort_unless(PermissoesFinanceiro::vende(auth()->user()), 403);

        // Só acha a da própria clínica; só há documento depois de autorizada.
        return NotaFiscal::query()->whereNotNull('emitida_em')->findOrFail($id);
    }
}
