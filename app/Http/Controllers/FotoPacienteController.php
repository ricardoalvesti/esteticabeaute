<?php

namespace App\Http\Controllers;

use App\Domain\Pacientes\FotoPaciente;
use App\Domain\Pacientes\Models\Paciente;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/** Foto do paciente para a equipe. Protegido por login e pela clínica ativa (ContaScope + RLS). */
class FotoPacienteController extends Controller
{
    public function ver(int $id): Response
    {
        $paciente = Paciente::withTrashed()->findOrFail($id);

        abort_unless($paciente->foto_path && Storage::disk('docs')->exists($paciente->foto_path), 404);

        return Storage::disk('docs')->response($paciente->foto_path, null, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function salvar(Request $request, int $id): JsonResponse
    {
        $paciente = Paciente::findOrFail($id);

        $request->validate([
            'foto' => ['required', 'file', 'max:8192', 'mimes:jpg,jpeg,png,webp'],
            'autorizada' => ['accepted'],
        ], [
            'foto.required' => 'Escolha ou tire uma foto.',
            'foto.max' => 'A foto é grande demais (máximo 8 MB).',
            'foto.mimes' => 'Envie uma foto JPG, PNG ou WEBP.',
            'autorizada.accepted' => 'Confirme que o paciente autorizou o uso da foto.',
        ]);

        try {
            FotoPaciente::salvar($paciente, $request->file('foto'));
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['url' => $paciente->fresh()->avatarUrl(), 'tem' => true]);
    }

    public function remover(int $id): JsonResponse
    {
        $paciente = Paciente::findOrFail($id);
        FotoPaciente::remover($paciente);

        return response()->json(['url' => $paciente->fresh()->avatarUrl(), 'tem' => false]);
    }
}
