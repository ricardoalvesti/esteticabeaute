<form method="post" action="{{ route('portal.exame') }}" enctype="multipart/form-data">
    @csrf
    @if($exameId)<input type="hidden" name="exame_id" value="{{ $exameId }}">@endif

    <label for="arquivo{{ $exameId ?? 'x' }}">Arquivo (PDF ou foto)</label>
    <input id="arquivo{{ $exameId ?? 'x' }}" type="file" name="arquivo" accept="application/pdf,image/jpeg,image/png" required>

    <label for="coleta{{ $exameId ?? 'x' }}">Data da coleta (opcional)</label>
    <input id="coleta{{ $exameId ?? 'x' }}" type="date" name="coletado_em" max="{{ \App\Support\Fuso::hoje()->toDateString() }}">

    <div class="acoes"><button class="btn-principal btn-largo" type="submit">Enviar exame</button></div>
</form>
