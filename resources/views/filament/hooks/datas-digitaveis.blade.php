{{-- Campos de data e hora: além de escolher no calendário, dá para digitar (dd/mm/aaaa ou dd/mm/aaaa hh:mm), com máscara durante a digitação. --}}
<style>
    .fi-input-wrp:has(.es-data-invalida) { box-shadow: 0 0 0 2px #dc2626; }
</style>
<script>
    (() => {
        if (window.__esDatasDigitaveis) return;
        window.__esDatasDigitaveis = true;

        const SEL = 'input.fi-fo-date-time-picker-display-text-input';
        const alvo = (e) => (e.target instanceof Element && e.target.matches(SEL)) ? e.target : null;
        const raiz = (i) => i.closest('[x-data]');
        const temHora = (r) => !!r?.querySelector('input[x-model\\.debounce="hour"]');
        const dados = (r) => {
            try {
                const d = r && window.Alpine ? window.Alpine.$data(r) : null;
                return d && typeof d.setDisplayText === 'function' ? d : null;
            } catch (e) { return null; }
        };

        function formatar(dig, hora) {
            let s = dig.slice(0, 2);
            if (dig.length > 2) s += '/' + dig.slice(2, 4);
            if (dig.length > 4) s += '/' + dig.slice(4, 8);
            if (hora && dig.length > 8) s += ' ' + dig.slice(8, 10);
            if (hora && dig.length > 10) s += ':' + dig.slice(10, 12);
            return s;
        }

        function preparar(i) {
            const hora = temHora(raiz(i));
            if (i.hasAttribute('readonly')) i.removeAttribute('readonly');
            if (i.getAttribute('inputmode') !== 'numeric') i.setAttribute('inputmode', 'numeric');
            if (i.getAttribute('autocomplete') !== 'off') i.setAttribute('autocomplete', 'off');
            const max = hora ? '16' : '10';
            if (i.getAttribute('maxlength') !== max) i.setAttribute('maxlength', max);
            if (!i.getAttribute('placeholder')) i.setAttribute('placeholder', hora ? 'dd/mm/aaaa hh:mm' : 'dd/mm/aaaa');
        }

        function marcar(i, invalida) {
            i.classList.toggle('es-data-invalida', invalida);
            invalida ? i.setAttribute('title', 'Data ou hora inválida') : i.removeAttribute('title');
        }

        // Converte os dígitos digitados em 'AAAA-MM-DD HH:mm:ss', ou null se não for uma data real.
        function converter(dig, hora) {
            const n = (a, b) => parseInt(dig.slice(a, b), 10);
            const d = n(0, 2), m = n(2, 4), a = n(4, 8), h = hora ? n(8, 10) : 0, mi = hora ? n(10, 12) : 0;
            const t = new Date(Date.UTC(a, m - 1, d));
            if (a < 1000 || t.getUTCFullYear() !== a || t.getUTCMonth() !== m - 1 || t.getUTCDate() !== d) return null;
            if (h > 23 || mi > 59) return null;
            const p = (v) => String(v).padStart(2, '0');
            return `${a}-${p(m)}-${p(d)} ${p(h)}:${p(mi)}:00`;
        }

        function processar(i, insercao) {
            const r = raiz(i), hora = temHora(r), d = dados(r);
            const bruto = i.value, pos = i.selectionStart ?? bruto.length;
            const noFim = pos >= bruto.length;
            const antes = bruto.slice(0, pos).replace(/\D/g, '').length;
            const dig = bruto.replace(/\D/g, '').slice(0, hora ? 12 : 8);
            const novo = formatar(dig, hora);

            if (novo !== bruto) {
                i.value = novo;
                let p = novo.length;
                if (!noFim) {
                    p = 0;
                    for (let c = 0, k = 0; c < novo.length && k < antes; c++) { if (/\d/.test(novo[c])) { k++; p = c + 1; } }
                    if (insercao && /\D/.test(novo[p] ?? '0')) p++;
                }
                i.setSelectionRange(p, p);
            }

            if (!d) return;

            if (dig.length === 0) { marcar(i, false); d.clearState(); return; }
            if (dig.length < (hora ? 12 : 8)) { marcar(i, false); return; }

            const texto = converter(dig, hora);
            const data = texto && window.dayjs ? window.dayjs.utc(texto) : null;
            if (!data || d.dateIsDisabled(data)) { marcar(i, true); return; }

            marcar(i, false);
            if (d.state !== texto) d.state = texto;
            if (d.isOpen?.()) d.focusedDate = data.locale(window.dayjs.locale());
        }

        // Depois do evento do próprio campo (x-model) já ter lido o texto com máscara.
        document.addEventListener('input', (e) => {
            const i = alvo(e);
            if (i) processar(i, (e.inputType || '').startsWith('insert'));
        }, true);

        document.addEventListener('paste', (e) => {
            const i = alvo(e);
            if (!i) return;
            const m = (e.clipboardData?.getData('text') || '').trim().match(/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2}))?/);
            if (!m) return;
            e.preventDefault();
            i.value = m[3] + m[2] + m[1] + (m[4] ? m[4] + m[5] : '');
            i.dispatchEvent(new Event('input', { bubbles: true }));
        }, true);

        // O campo do Filament trata Backspace/Delete/setas como atalhos do calendário; aqui servem para editar o texto.
        document.addEventListener('keydown', (e) => {
            const i = alvo(e);
            if (!i) return;
            if (['Backspace', 'Delete', 'ArrowLeft', 'ArrowRight', 'Home', 'End', ' '].includes(e.key)) {
                e.stopPropagation();
                if (e.key === ' ') e.preventDefault();
            } else if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !/\d/.test(e.key)) {
                e.preventDefault();
            }
        }, true);

        // Clicar abre o calendário sem tirar o cursor do campo, para continuar digitando.
        document.addEventListener('click', (e) => {
            const i = alvo(e);
            if (!i) return;
            e.stopPropagation();
            const d = dados(raiz(i));
            if (d && !d.isOpen()) d.togglePanelVisibility(false);
        }, true);

        // Ao sair do campo, texto incompleto ou inválido volta para o valor que está valendo.
        document.addEventListener('focusout', (e) => {
            const i = alvo(e);
            if (!i) return;
            const r = raiz(i);
            if (e.relatedTarget && r?.contains(e.relatedTarget)) return;
            marcar(i, false);
            dados(r)?.setDisplayText();
        }, true);

        document.addEventListener('focusin', (e) => { const i = alvo(e); if (i) preparar(i); }, true);

        const preparaTodos = (no) => (no.querySelectorAll ? no.querySelectorAll(SEL) : []).forEach(preparar);
        new MutationObserver((lista) => {
            for (const m of lista) {
                if (m.type === 'attributes') { if (m.target.matches?.(SEL)) preparar(m.target); continue; }
                m.addedNodes.forEach((n) => { if (n.nodeType === 1) { if (n.matches(SEL)) preparar(n); preparaTodos(n); } });
            }
        }).observe(document.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: ['readonly', 'placeholder'] });
        preparaTodos(document);
    })();
</script>
