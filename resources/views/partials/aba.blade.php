{{--
    Aba do navegador: o mesmo texto em todas as telas e a logo pulsando.
    Nos painéis entra no começo do <head>: vale o primeiro <title> da página, e não o que o Filament monta.
    Os navegadores não animam o ícone sozinhos, então o script troca os quadros.
    Quem pede "reduzir movimento" no aparelho vê a logo parada.
--}}
<title>Harmonisys - Gestão, Estética e Saúde</title>
<script>
    (function () {
        // A navegação sem recarregar executa isto de novo; um só pulso basta.
        if (window.esAbaPulsante || matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }
        window.esAbaPulsante = true;

        var logo = new Image();
        logo.onload = function () {
            var quadros = [], total = 9, lado = 64;
            for (var i = 0; i < total; i++) {
                var tela = document.createElement('canvas');
                tela.width = tela.height = lado;
                var tamanho = lado * (1 - .26 * i / (total - 1)), margem = (lado - tamanho) / 2;
                tela.getContext('2d').drawImage(logo, margem, margem, tamanho, tamanho);
                quadros.push(tela.toDataURL('image/png'));
            }

            var inicio = Date.now(), atual = -1;
            setInterval(function () {
                // Em segundo plano o navegador só permite cerca de uma troca por segundo: alterna entre cheia e pequena.
                var quadro = document.hidden
                    ? (atual === 0 ? total - 1 : 0)
                    : Math.round((1 - Math.cos((Date.now() - inicio) / 2000 * 2 * Math.PI)) / 2 * (total - 1));
                var icone = document.querySelector('link[rel="icon"]');
                if (icone && (quadro !== atual || icone.href !== quadros[quadro])) { icone.href = quadros[quadro]; }
                atual = quadro;
            }, 125);
        };
        logo.src = @js(asset('img/favicon.svg').'?v=4');
    })();
</script>
