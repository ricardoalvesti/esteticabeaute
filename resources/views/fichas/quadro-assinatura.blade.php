{{-- Quadro de assinatura: grava o desenho (PNG) no campo oculto "assinatura" ao enviar. --}}
<strong id="rotulo-assinatura">{{ $rotulo }}</strong>
<div class="quadro">
    <canvas id="assinatura-canvas" width="720" height="240" aria-labelledby="rotulo-assinatura"></canvas>
    <button type="button" id="assinatura-limpar">Limpar</button>
</div>
<input type="hidden" name="assinatura" id="assinatura">
<script>
(() => {
    const canvas = document.getElementById('assinatura-canvas');
    const campo = document.getElementById('assinatura');
    const ctx = canvas.getContext('2d');
    let desenhando = false, riscou = false;
    ctx.lineWidth = 3.5; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#1f2a28';
    const ponto = e => { const r = canvas.getBoundingClientRect(); return [(e.clientX - r.left) * canvas.width / r.width, (e.clientY - r.top) * canvas.height / r.height]; };
    canvas.addEventListener('pointerdown', e => { desenhando = true; canvas.setPointerCapture(e.pointerId); ctx.beginPath(); ctx.moveTo(...ponto(e)); e.preventDefault(); });
    canvas.addEventListener('pointermove', e => { if (!desenhando) return; ctx.lineTo(...ponto(e)); ctx.stroke(); riscou = true; });
    ['pointerup', 'pointercancel'].forEach(t => canvas.addEventListener(t, () => desenhando = false));
    document.getElementById('assinatura-limpar').addEventListener('click', () => { ctx.clearRect(0, 0, canvas.width, canvas.height); riscou = false; });
    const form = canvas.closest('form');
    form.addEventListener('submit', () => {
        campo.value = riscou ? canvas.toDataURL('image/png') : '';
        form.querySelectorAll('button[type=submit]').forEach(b => b.disabled = true);
    });
    window.addEventListener('pageshow', () => form.querySelectorAll('button[type=submit]').forEach(b => b.disabled = false));
})();
</script>
