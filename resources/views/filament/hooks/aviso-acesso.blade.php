@if (session('aviso_acesso'))
    <div role="alert" style="margin-bottom:1rem;padding:.8rem 1rem;border-radius:1rem;background:var(--es-rose-soft,#fbe7ea);color:#8a2840;font-size:.9rem;font-weight:600">
        {{ session('aviso_acesso') }}
    </div>
@endif
