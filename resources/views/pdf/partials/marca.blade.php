{{-- Logo e nome da clínica. O tamanho fica aqui para ser igual em todos os documentos. --}}
<div class="clinica" style="display:flex;align-items:center;gap:11px;font-size:19px;font-weight:700;color:#322d30">
    <img src="{{ \App\Domain\Contas\LogoDaClinica::dataUri($conta) }}" alt="" style="height:42px;max-width:130px;object-fit:contain;flex:none">
    <span>{{ $conta->nome }}</span>
</div>
