<?php

namespace App\Domain\Aplicacao;

use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;

/**
 * Desenho vetorial próprio do rosto para o mapa de aplicação: três vistas (lado direito, frente, lado esquerdo),
 * feminino e masculino, camada de pele ou de músculos. Espaço de coordenadas: 200 x 262.
 * Lado D = direito do paciente (esquerda da imagem na vista de frente).
 */
class RostoAnatomico
{
    public const LARGURA = 200;

    public const ALTURA = 262;

    public const VISTAS = ['d' => 'Lado direito', 'f' => 'Frente', 'e' => 'Lado esquerdo'];

    /** Regiões numeradas (a numeração aparece no desenho e na tabela). */
    public const REGIOES = [
        1 => 'Frontal', 2 => 'Glabelar', 3 => 'Temporal', 4 => 'Orbicular dos olhos', 5 => 'Infra-orbital', 6 => 'Malar', 7 => 'Nariz',
        8 => 'Lábios', 9 => 'Nasolabial', 10 => 'Labiomentual', 11 => 'Mento', 12 => 'Mandíbula (ângulo)', 13 => 'Submento', 14 => 'Cervical',
    ];

    /** Regiões da toxina botulínica, pelos músculos. "Outras" não tem zona no desenho: escolhe-se na lista. */
    public const REGIOES_TOXINA = [
        1 => 'Frontal', 2 => 'Corrugador', 3 => 'Prócero', 4 => 'Orbicular dos olhos', 5 => 'Nariz', 6 => 'Orbicular da boca', 7 => 'Mentoniano', 8 => 'Outras',
    ];

    public const CONJUNTOS = ['padrao' => 'Regiões da face', 'toxina' => 'Músculos (toxina)', 'foto' => 'Tabela anatômica'];

    /** Rostos que a clínica pode escolher. Todos têm olhos, nariz, boca e queixo no mesmo lugar: as zonas valem para os dois. */
    public const ROSTOS = ['foto' => 'Rostos originais', 'ilustrado' => 'Rostos novos'];

    /** Regiões e ordem da tabela usada nos mapas sobre a foto (todas as fichas). */
    public const REGIOES_FOTO = [
        1 => 'Frontal', 2 => 'Temporal', 3 => 'Glabelar', 4 => 'Orbicular dos olhos', 5 => 'Infra-orbital', 6 => 'Zigomático', 7 => 'Malar', 8 => 'Nariz',
        9 => 'Lábios', 10 => 'Nasolabial', 11 => 'Labiomentual', 12 => 'Mandíbula (ângulo)', 13 => 'Mandíbula (corpo)', 14 => 'Mento', 15 => 'Submento', 16 => 'Cervical',
    ];

    /** Zonas sobre a foto feminina de frente (mesmo espaço 200 x 262). */
    private const ZONAS_FOTO = [
        [1, 100, 84], [2, 58, 98], [2, 142, 98], [3, 100, 108], [4, 57, 121], [4, 143, 121], [5, 78, 137], [5, 122, 137], [6, 58, 142], [6, 142, 142],
        [7, 71, 154], [7, 129, 154], [8, 100, 149], [9, 100, 184], [10, 83, 170], [10, 117, 170], [11, 85, 196], [11, 115, 196], [12, 60, 172], [12, 140, 172],
        [13, 69, 193], [13, 131, 193], [14, 100, 208], [15, 100, 224], [16, 100, 242],
    ];

    /** Distância do meio do rosto em que o ponto não é nem direito nem esquerdo. */
    private const FAIXA_CENTRAL = 3;

    /** Cor da bolinha conforme as unidades. Fora de 1 a 4 U, rosa escuro; em mL e frascos, uma cor só. */
    private const CORES_UNIDADES = ['1' => '#1e88e5', '2' => '#fdd835', '3' => '#43a047', '4' => '#fb8c00'];

    public const COR_OUTRO = '#d81b60';

    public const COR_UNICA = '#c13d5c';

    public static function cor(float $u, string $unidade = 'U'): string
    {
        if ($unidade !== 'U') {
            return self::COR_UNICA;
        }

        return self::CORES_UNIDADES[(string) $u] ?? self::COR_OUTRO;
    }

    /** @return array<string, string> */
    public static function coresUnidades(): array
    {
        return self::CORES_UNIDADES;
    }

    public static function caminhoFoto(string $sexo, ?string $rosto = null): string
    {
        return 'img/mapa/rosto-'.(self::rostoValido($rosto) === 'ilustrado' ? 'ilustrado-' : '').($sexo === 'm' ? 'm' : 'f').'.jpg';
    }

    public static function rostoValido(?string $rosto): string
    {
        return isset(self::ROSTOS[$rosto ?? '']) ? $rosto : 'foto';
    }

    /** Rosto configurado pela clínica em uso, para mapas novos e fichas em branco. */
    public static function rostoDaClinica(): string
    {
        $id = app(ContaAtual::class)->id();

        return self::rostoValido($id ? Conta::whereKey($id)->value('mapa_rosto') : null);
    }

    /** No rosto masculino olhos, nariz e boca ficam um pouco mais altos. */
    private static function zonasFoto(string $sexo): array
    {
        if ($sexo !== 'm') {
            return self::ZONAS_FOTO;
        }

        return array_map(function (array $z) {
            [$r, $x, $y] = $z;
            $sobe = match (true) {
                $y >= 100 && $y < 135 => 6,
                $y >= 135 && $y < 165 => 8,
                $y >= 165 && $y < 200 => 5,
                $y >= 200 && $y < 215 => 3,
                default => 0,
            };

            return [$r, $x - 2, $y - $sobe];
        }, self::ZONAS_FOTO);
    }

    /** Rosto de frente em foto, com os pontos como bolinhas coloridas (para os PDFs). */
    public static function svgFoto(string $sexo, array $pontos, string $unidade = 'U', ?string $rosto = null, ?string $fundoJpeg = null, array $tracos = []): string
    {
        // Fundo: a foto do próprio paciente (bytes do disco) ou o rosto padrão da clínica.
        $foto = 'data:image/jpeg;base64,'.base64_encode($fundoJpeg ?? (string) file_get_contents(public_path(self::caminhoFoto($sexo, $rosto))));
        $s = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.self::LARGURA.' '.self::ALTURA.'" class="face"><image href="'.$foto.'" width="'.self::LARGURA.'" height="'.self::ALTURA.'" preserveAspectRatio="xMidYMid slice"/>';

        if ($d = self::caminhoTracos($tracos)) {
            $s .= '<path d="'.$d.'" fill="none" stroke="#7a52a3" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" stroke-opacity=".85"/>';
        }

        foreach ($pontos as $p) {
            $s .= '<circle cx="'.(float) $p['x'].'" cy="'.(float) $p['y'].'" r="2.4" fill="'.self::cor((float) $p['u'], $unidade).'" stroke="#fff" stroke-width=".6"/>';
        }

        return $s.'</svg>';
    }

    /** Rosto de um mapa salvo (com a foto do paciente e o desenho à mão, se houver). */
    public static function svgDoMapa(\App\Domain\Aplicacao\Models\MapaAplicacao $mapa, string $unidade): string
    {
        $disco = \Illuminate\Support\Facades\Storage::disk('docs');
        $fundo = $mapa->foto_fundo_path && $disco->exists($mapa->foto_fundo_path) ? $disco->get($mapa->foto_fundo_path) : null;

        return self::svgFoto($mapa->sexo ?? 'f', $mapa->pontos ?? [], $unidade, $mapa->rosto, $fundo, $mapa->tracos ?? []);
    }

    /** Traços livres [[ [x, y], ... ], ...] num único caminho SVG. */
    public static function caminhoTracos(array $tracos): string
    {
        return collect($tracos)->filter(fn ($t) => is_array($t) && count($t) > 1)
            ->map(fn (array $t) => 'M'.collect($t)->map(fn ($p) => round((float) $p[0], 1).' '.round((float) $p[1], 1))->implode(' L'))
            ->implode(' ');
    }

    /** Texto da coluna "Quantidade (dir. / esq.)". */
    public static function quantidade(array $linha): string
    {
        $partes = [];

        if ($linha['d'] + $linha['e'] > 0) {
            $partes[] = Diluicao::formatar($linha['d']).' / '.Diluicao::formatar($linha['e']);
        }

        if (($linha['c'] ?? 0) > 0) {
            $partes[] = Diluicao::formatar($linha['c']).' centro';
        }

        return implode(' + ', $partes);
    }

    private const ZONAS_TOXINA_FRENTE = [[1, 100, 50], [2, 84, 84], [2, 116, 84], [3, 100, 96], [4, 52, 100], [4, 148, 100], [5, 100, 122], [6, 86, 152], [6, 114, 152], [7, 100, 180]];

    private const ZONAS_TOXINA_PERFIL = [[1, 84, 66], [2, 72, 84], [3, 66, 96], [4, 100, 96], [5, 70, 118], [6, 80, 152], [7, 82, 182]];

    public static function regioes(string $conjunto = 'padrao'): array
    {
        return match ($conjunto) {
            'toxina' => self::REGIOES_TOXINA,
            'foto' => self::REGIOES_FOTO,
            default => self::REGIOES,
        };
    }

    private const ZONAS_FRENTE = [[1, 100, 50], [2, 100, 86], [3, 66, 66], [3, 134, 66], [4, 66, 102], [4, 134, 102], [5, 84, 114], [5, 116, 114], [6, 72, 128], [6, 128, 128], [7, 100, 122], [8, 100, 154], [9, 86, 142], [9, 114, 142], [10, 100, 168], [11, 100, 180], [12, 64, 160], [12, 136, 160], [13, 100, 198], [14, 100, 226]];

    private const ZONAS_PERFIL = [[1, 84, 66], [2, 76, 84], [3, 110, 84], [4, 96, 96], [5, 84, 108], [6, 102, 120], [9, 78, 138], [8, 74, 148], [10, 76, 168], [11, 80, 184], [12, 118, 168], [13, 96, 198], [14, 112, 224]];

    /** Zonas de uma vista: lista de [região, x, y]. A vista do lado direito é o perfil espelhado. */
    public static function zonas(string $vista, string $conjunto = 'padrao', string $sexo = 'f'): array
    {
        if ($conjunto === 'foto') {
            return $vista === 'f' ? self::zonasFoto($sexo) : [];
        }

        $toxina = $conjunto === 'toxina';

        if ($vista === 'f') {
            return $toxina ? self::ZONAS_TOXINA_FRENTE : self::ZONAS_FRENTE;
        }

        return array_map(fn ($z) => [$z[0], $vista === 'd' ? self::LARGURA - $z[1] : $z[1], $z[2]], $toxina ? self::ZONAS_TOXINA_PERFIL : self::ZONAS_PERFIL);
    }

    public static function regiaoMaisProxima(string $vista, float $x, float $y, string $conjunto = 'padrao', string $sexo = 'f'): int
    {
        $melhor = 1;
        $menor = PHP_FLOAT_MAX;

        foreach (self::zonas($vista, $conjunto, $sexo) as [$r, $zx, $zy]) {
            $d = ($zx - $x) ** 2 + ($zy - $y) ** 2;

            if ($d < $menor) {
                $menor = $d;
                $melhor = $r;
            }
        }

        return $melhor;
    }

    /** Lado do paciente ao qual o ponto pertence: 'D' ou 'E'. */
    public static function lado(string $vista, float $x): string
    {
        return match ($vista) {
            'd' => 'D',
            'e' => 'E',
            default => $x < self::LARGURA / 2 ? 'D' : 'E',
        };
    }

    /** SVG interno (sem a tag <svg>) do desenho de uma vista. */
    public static function desenho(string $vista, string $sexo = 'f', bool $musculos = false): string
    {
        $sexo = $sexo === 'm' ? 'm' : 'f';

        return match ($vista) {
            'f' => self::frente($sexo, $musculos),
            'd' => '<g transform="translate(200,0) scale(-1,1)">'.self::perfil($sexo, $musculos).'</g>',
            default => self::perfil($sexo, $musculos),
        };
    }

    /** Paleta do desenho: pele, sombra, cabelo, íris, lábios e roupa. */
    private static function cores(string $sexo, bool $mus): array
    {
        $f = $sexo === 'f';

        return [
            'pele' => $mus ? '#e8a596' : ($f ? '#f3d2bf' : '#e6bb9f'),
            'sombra' => $mus ? '#b8655a' : ($f ? '#d4a088' : '#bf8b6e'),
            'cabelo' => $f ? '#4a3128' : '#2f2622',
            'mecha' => $f ? '#6b4a3c' : '#4a3d36',
            'iris' => '#6b4a32',
            'labio1' => $f ? '#c0606e' : '#b77a6e',
            'labio2' => $f ? '#d68390' : '#c98f82',
            'roupa' => $mus ? '#d98c7d' : ($f ? '#e9dfe4' : '#d3dce6'),
        ];
    }

    /** Repete metade do rosto do outro lado (o desenho de frente é simétrico). */
    private static function espelho(string $svg): string
    {
        return $svg.'<g transform="translate(200,0) scale(-1,1)">'.$svg.'</g>';
    }

    /** Cores da camada de músculos: fundo, ventre do músculo, fibras claras, contorno e glândula parótida. */
    private const MUSC_BASE = '#cd7d6f';

    private const MUSC = '#dc8f7f';

    private const MUSC_CLARO = '#f6c6b8';

    private const MUSC_CONTORNO = '#93453b';

    /** Um músculo: ventre preenchido, contorno fino e fibras claras. */
    private static function musculo(string $d, string $fibras = '', bool $parImpar = false): string
    {
        $regra = $parImpar ? ' fill-rule="evenodd"' : '';

        return '<path d="'.$d.'"'.$regra.' fill="'.self::MUSC.'" stroke="'.self::MUSC_CONTORNO.'" stroke-width=".5" stroke-opacity=".6"/>'
            .($fibras !== '' ? '<path d="'.$fibras.'" stroke="'.self::MUSC_CLARO.'" stroke-width=".5" fill="none" opacity=".8" stroke-linecap="round"/>' : '');
    }

    /** Músculos da face, vista de frente (metade direita do paciente, espelhada). */
    private static function musculosFrente(): string
    {
        $metade =
            // Temporal (a parte que aparece abaixo do cabelo).
            self::musculo('M58 70 C58 64 60 60 63 58 L66 86 C62 90 59 94 58 98 Z', 'M60 66 L62 92 M62.5 62 L64 88')
            // Frontal.
            .self::musculo('M98 46 C84 43 68 49 62 63 C60 71 62 80 66 86 C76 82 88 81 97 85 Z', 'M66 64 L67 84 M70 56 L71 83 M75 51 L76 82 M80 48 L81 82 M85 47 L86 82 M90 46 L91 83 M95 46 L95 84')
            // Masseter.
            .self::musculo('M57 114 L67 112 C69 130 70 150 70 168 L62 172 C58 152 56 132 57 114 Z', 'M58 120 L64 170 M61 116 L67 168 M64 114 L69 164')
            // Bucinador.
            .self::musculo('M68 132 C75 133 81 139 83 147 C77 150 71 151 67 149 Z', 'M69 137 L81 141 M68 143 L82 146')
            // Zigomático maior e menor.
            .self::musculo('M58 112 L64 108 C72 122 80 136 87 148 L83 151 C75 138 66 124 58 112 Z', 'M60 110.5 L85 149.5 M62 109.5 L86.5 148')
            .self::musculo('M66 112 L71 110 C76 122 82 134 86 144 L83 145 C78 134 72 122 66 112 Z', 'M68.5 111 L84.5 144.5')
            // Levantador do lábio superior e levantador do lábio e da asa do nariz.
            .self::musculo('M73 110 L84 110 C85 120 87 130 89 141 L84.5 142 C81 132 77 120 73 110 Z', 'M76 112 L86 140 M80 111 L88 140')
            .self::musculo('M91 104 C88 114 86 126 86 138 L89.5 139 C90 128 92 116 94.5 106 Z', 'M92 108 L87.5 137')
            // Nasal.
            .self::musculo('M95 106 C92 112 91 118 92 124 C95 122 97 116 97 108 Z', 'M94 110 L94.5 121')
            // Risório.
            .self::musculo('M63 150 L82 151 L82 153.5 L63 154.5 Z', 'M64 152.2 L81 152.2')
            // Depressor do ângulo da boca e depressor do lábio inferior.
            .self::musculo('M84 155 L74 180 C80 182 86 183 91 182 Z', 'M84 157 L77 180 M85 158 L83 182 M86 158 L89 181')
            .self::musculo('M92 160 L88 180 L98.5 182 L98.5 162 Z', 'M93 162 L91 180 M96 162 L95.5 181')
            // Corrugador do supercílio.
            .self::musculo('M97 88 C89 84.5 80 84.5 72 88.5 C80 87.5 89 88.5 97 91.5 Z', 'M75 88 L95 89.5')
            // Orbicular do olho (anel em volta da pálpebra).
            .self::musculo('M67 97 A17 12.5 0 1 0 101 97 A17 12.5 0 1 0 67 97 Z M74 97 A10 4.6 0 1 1 94 97 A10 4.6 0 1 1 74 97 Z',
                'M70 97 A14 10 0 1 0 98 97 A14 10 0 1 0 70 97 M72 97 A12 7.6 0 1 0 96 97 A12 7.6 0 1 0 72 97', true);

        return self::espelho($metade)
            // Mentual.
            .self::musculo('M93.5 172 A6.5 7 0 1 0 106.5 172 A6.5 7 0 1 0 93.5 172 Z', 'M97 166 L96 178 M100 165 L100 179 M103 166 L104 178')
            // Orbicular da boca.
            .self::musculo('M81 153 A19 13 0 1 0 119 153 A19 13 0 1 0 81 153 Z', 'M84 153 A16 10.5 0 1 0 116 153 A16 10.5 0 1 0 84 153 M87 153 A13 8 0 1 0 113 153 A13 8 0 1 0 87 153')
            // Prócero.
            .self::musculo('M95.5 86 L104.5 86 L103.5 106 L96.5 106 Z', 'M98 86 L98 106 M100 86 L100 106 M102 86 L102 106');
    }

    /** Na camada de músculos as costeletas (masculino) ficariam como barras sobre o músculo: saem. */
    private static function semCosteletas(string $cabelo): string
    {
        return preg_replace('/<path d="M(57\.5 84|117 82) [^>]+\/>/', '', $cabelo);
    }

    /** Sombra nas laterais e luz na testa, nariz e queixo: dá volume à camada de músculos. */
    private static function volumesMusculos(): string
    {
        return self::espelho('<path d="M58 70 C56 110 62 150 84 180 C76 156 68 124 66 88 Z" fill="'.self::MUSC_CONTORNO.'" opacity=".18"/>')
            .'<ellipse cx="100" cy="62" rx="22" ry="11" fill="#fff" opacity=".14"/>'
            .'<ellipse cx="100" cy="172" rx="8" ry="5" fill="#fff" opacity=".1"/>'
            .self::espelho('<ellipse cx="74" cy="122" rx="9" ry="7" fill="#fff" opacity=".08"/>');
    }

    /** Pescoço e colo de frente: platisma, esternocleidomastoideo e clavículas. */
    private static function pescocoMusculosFrente(bool $f): string
    {
        $forma = $f
            ? 'M80 160 C82 184 80 206 72 230 C58 238 34 242 10 262 L190 262 C166 242 142 238 128 230 C120 206 118 184 120 160 Z'
            : 'M74 158 C76 184 72 206 64 228 C50 236 26 240 4 262 L196 262 C174 240 150 236 136 228 C128 206 124 184 126 158 Z';

        return '<path d="'.$forma.'" fill="'.self::MUSC_BASE.'"/>'
            .self::espelho(
                '<path d="M82 178 L76 232 M87 182 L82 238 M92 186 L89 242 M70 236 L40 254 M64 240 L28 260 M76 238 L54 258" stroke="'.self::MUSC_CLARO.'" stroke-width=".5" fill="none" opacity=".7"/>'
                .self::musculo('M66 168 L74 166 C82 194 92 222 98 240 L90 240 C82 218 72 194 66 168 Z', 'M70 167 L94 240 M68 168 L91 238')
                .'<path d="M58 246 Q78 236 95 245" stroke="'.self::MUSC_CONTORNO.'" stroke-width=".9" fill="none" opacity=".55"/>'
            )
            .'<path d="M93 190 L107 190 L106 244 L94 244 Z" fill="'.self::MUSC.'" opacity=".55"/>'
            .'<path d="M82 172 Q100 194 118 172 L118 186 Q100 202 82 186 Z" fill="'.self::MUSC_CONTORNO.'" opacity=".22"/>';
    }

    /** Músculos da face de perfil (voltado para a esquerda). */
    private static function musculosPerfil(): string
    {
        $lobulos = '';
        foreach ([[122, 118], [126, 124], [122, 130], [127, 136], [123, 142], [129, 128]] as [$x, $y]) {
            $lobulos .= '<circle cx="'.$x.'" cy="'.$y.'" r="3" fill="#f5dc96" opacity=".8"/>';
        }

        return
            // Temporal.
            self::musculo('M106 60 C118 56 130 62 130 78 C126 90 118 98 110 102 C108 88 106 74 106 60 Z', 'M110 60 L112 100 M118 58 L114 99 M125 62 L117 98')
            // Frontal.
            .self::musculo('M74 64 C75 56 88 50 104 52 L108 78 C96 80 86 82 76 85 C74 78 73 71 74 64 Z', 'M78 60 L77 84 M84 55 L83 83 M90 53 L90 81 M97 52 L98 80 M103 52 L105 79')
            // Masseter.
            .self::musculo('M103 116 L121 112 C123 132 124 150 122 168 L106 176 C102 156 101 136 103 116 Z', 'M106 116 L110 174 M111 115 L115 172 M116 114 L119 170')
            // Glândula parótida (amarela, à frente da orelha).
            .'<path d="M118 112 C126 110 132 118 132 130 C131 142 125 150 119 148 C121 138 122 124 118 112 Z" fill="#e8c46e" stroke="#b18a3a" stroke-width=".5"/>'.$lobulos
            // Bucinador.
            .self::musculo('M84 132 C92 132 100 138 103 146 C96 150 88 150 82 148 Z', 'M85 137 L101 141 M84 144 L102 146')
            // Zigomático maior e menor.
            .self::musculo('M104 108 L110 112 C100 124 90 136 82 146 L78 143 C88 132 96 120 104 108 Z', 'M107 110 L80 144.5')
            .self::musculo('M96 106 L101 108 C94 120 86 132 80 142 L77.5 140 C84 128 90 116 96 106 Z', 'M98.5 107 L79 141')
            // Levantadores do lábio superior.
            .self::musculo('M84 102 L90 104 C86 116 82 128 79 140 L75 139 C78 126 81 114 84 102 Z', 'M87 103 L77 139.5')
            // Nasal.
            .self::musculo('M76 98 C74 106 71 114 70 118 L76 118 C78 112 80 104 80 98 Z', 'M78 100 L73 117')
            // Depressores e mentual.
            .self::musculo('M80 152 L86 178 L96 177 Z', 'M81 154 L91 177')
            .self::musculo('M75 157 L76 172 L84 174 L80 156 Z', 'M78 158 L80 172')
            .self::musculo('M69 166 A4.5 6 0 1 0 78 166 A4.5 6 0 1 0 69 166 Z', 'M72 161 L72 171 M75 161 L75.5 171')
            // Orbicular da boca.
            .self::musculo('M67.5 146 A8.5 11 0 1 0 84.5 146 A8.5 11 0 1 0 67.5 146 Z', 'M70 146 A6 8 0 1 0 82 146 A6 8 0 1 0 70 146')
            // Orbicular do olho.
            .self::musculo('M76 91 A11 9 0 1 0 98 91 A11 9 0 1 0 76 91 Z M80 91.5 A6 3 0 1 1 92 91.5 A6 3 0 1 1 80 91.5 Z', 'M78.5 91 A8.5 6.8 0 1 0 95.5 91 A8.5 6.8 0 1 0 78.5 91', true);
    }

    /** Pescoço de perfil: platisma, esternocleidomastoideo e ombro. */
    private static function pescocoMusculosPerfil(bool $f): string
    {
        $pomo = $f ? '' : '<path d="M91 198 Q86 205 91 212" stroke="'.self::MUSC_CONTORNO.'" stroke-width="1" fill="none" opacity=".6"/>';

        return '<path d="M88 182 C92 204 94 226 92 248 C80 250 40 252 12 262 L188 262 C176 250 160 244 140 242 C134 222 134 192 140 162 C144 150 146 140 147 128 L118 150 Z" fill="'.self::MUSC_BASE.'"/>'
            .'<path d="M100 186 L110 250 M108 184 L122 248 M94 196 L98 250 M150 246 L180 260 M144 244 L166 260" stroke="'.self::MUSC_CLARO.'" stroke-width=".5" fill="none" opacity=".7"/>'
            .self::musculo('M128 132 L138 130 C132 170 116 212 102 250 L92 250 C106 210 120 170 128 132 Z', 'M133 131 L97 250 M131 132 L95 248')
            .$pomo;
    }

    private static function frente(string $sexo, bool $mus): string
    {
        $f = $sexo === 'f';
        $c = self::cores($sexo, false);
        $p = $c['pele'];
        $s = $c['sombra'];
        $h = $c['cabelo'];

        // Cabelo de trás (só feminino: cai atrás dos ombros).
        $cabeloAtras = $f ? self::espelho('<path d="M60 66 C42 106 40 170 44 240 L86 240 C82 210 82 180 84 162 L70 150 C66 130 64 110 66 96 Z" fill="'.$h.'"/><path d="M84 162 C80 190 80 214 84 240 L92 240 C88 214 88 188 90 166 Z" fill="#000" opacity=".25"/>') : '';

        // Pescoço, sombra do queixo, roupa e clavículas.
        $pescoco = $f
            ? '<path d="M80 160 C82 184 80 206 72 230 C64 234 54 236 48 240 L152 240 C146 236 136 234 128 230 C120 206 118 184 120 160 Z" fill="'.$p.'"/>'
            : '<path d="M74 158 C76 184 72 206 64 228 C56 232 46 234 40 238 L160 238 C154 234 144 232 136 228 C128 206 124 184 126 158 Z" fill="'.$p.'"/>';
        $pescoco .= '<rect x="70" y="228" width="60" height="34" fill="'.$p.'"/>';
        $pescoco .= '<path d="M82 172 Q100 194 118 172 L118 186 Q100 202 82 186 Z" fill="'.$s.'" opacity=".4"/>';
        $pescoco .= self::espelho('<path d="M86 192 C88 208 86 220 80 230" stroke="'.$s.'" stroke-width="1" fill="none" opacity=".45"/><path d="M58 236 Q76 230 92 238" stroke="'.$s.'" stroke-width="1.1" fill="none" opacity=".5"/>');
        $roupa = $f
            ? '<path d="M0 262 C6 248 30 240 52 238 Q100 268 148 238 C170 240 194 248 200 262 Z" fill="'.$c['roupa'].'"/>'
            : '<path d="M0 262 C4 246 28 238 50 236 Q100 262 150 236 C172 238 196 246 200 262 Z" fill="'.$c['roupa'].'"/>';

        // Orelhas (atrás do rosto).
        $orelhas = self::espelho('<path d="M60 94 C52 88 46 96 47 106 C48 116 53 124 61 128 Z" fill="'.$p.'"/><path d="M57 99 C52 98 51 106 53 112 C54 118 57 121 60 121" stroke="'.$s.'" stroke-width=".9" fill="none"/>');

        // Contorno do rosto.
        $rosto = $f
            ? 'M100 32 C72 32 57 56 57 92 C57 114 62 134 71 150 C79 165 89 177 100 181 C111 177 121 165 129 150 C138 134 143 114 143 92 C143 56 128 32 100 32 Z'
            : 'M100 28 C70 28 57 54 57 90 C57 116 60 140 66 156 C72 172 84 186 100 189 C116 186 128 172 134 156 C140 140 143 116 143 90 C143 54 130 28 100 28 Z';
        $face = '<path d="'.$rosto.'" fill="'.$p.'"/>';

        // Volumes: laterais do rosto, maçãs, testa, queixo.
        $face .= self::espelho('<path d="M60 96 C61 126 70 156 92 182 C82 160 72 132 70 100 Z" fill="'.$s.'" opacity=".22"/>');
        $face .= self::espelho('<ellipse cx="76" cy="124" rx="10" ry="6" fill="#e08a8a" opacity="'.($f ? '.22' : '.1').'"/>');
        $face .= '<ellipse cx="100" cy="60" rx="24" ry="12" fill="#fff" opacity=".12"/>';
        $face .= '<ellipse cx="100" cy="174" rx="10" ry="4" fill="'.$s.'" opacity=".2"/>';
        if (! $f) {
            $face .= '<path d="M64 140 C68 166 84 186 100 189 C116 186 132 166 136 140 C130 160 116 176 100 178 C84 176 70 160 64 140 Z" fill="#3a2e28" opacity=".08"/>';
        }

        // Olhos: cavidade, branco, íris, pupila, brilho, pálpebras.
        $olho = '<ellipse cx="84" cy="96" rx="12" ry="6.5" fill="'.$s.'" opacity=".2"/>'
            .'<path d="M74.5 98 C78 94 90 93.5 93.5 97.5 C90 100.8 78.5 101.3 74.5 98 Z" fill="#f7f1ec"/>'
            .'<circle cx="84" cy="97.4" r="3.4" fill="'.$c['iris'].'"/><circle cx="84" cy="97.4" r="1.6" fill="#1f1410"/><circle cx="85.2" cy="96.4" r=".8" fill="#fff"/>'
            .'<path d="M74 98 C78 93 90 92.6 94 97" stroke="#3d2a22" stroke-width="'.($f ? '1.4' : '1.1').'" fill="none" stroke-linecap="round"/>'
            .'<path d="M76 93.6 C80 90.6 88.5 90.4 92 92.8" stroke="'.$s.'" stroke-width=".7" fill="none" opacity=".8"/>'
            .'<path d="M76 100 C81 102 88 102 92.5 99.5" stroke="'.$s.'" stroke-width=".6" fill="none" opacity=".6"/>';
        if ($f) {
            $olho .= '<path d="M74.5 97.2 L72.3 95.6 M76 95.4 L74.6 93.5" stroke="#3d2a22" stroke-width=".7" stroke-linecap="round"/>';
        }

        // Sobrancelhas.
        $sobrancelha = $f
            ? '<path d="M68 87 C74 80.5 86 78.5 96 82 C88 81.5 78 82.5 69.5 88.5 Z" fill="'.$h.'"/>'
            : '<path d="M66 87.5 C72 80 86 78 97 81.5 L97 85 C86 83 76 84 67.5 90.5 Z" fill="'.$h.'"/>';

        // Nariz: sombra do dorso, asas, narinas, ponta.
        $nariz = self::espelho(
            '<path d="M94 96 C95 108 93 118 90 125" stroke="'.$s.'" stroke-width="1" fill="none" opacity=".55"/>'
            .'<path d="M90 124 C86 127 86 133 91 135 C93 136 95 135 96 134" stroke="'.$s.'" stroke-width="1.1" fill="none"/>'
            .'<ellipse cx="95" cy="133.2" rx="2.6" ry="1.3" fill="#8d5a48" opacity=".65"/>'
        );
        $nariz .= '<ellipse cx="100" cy="129" rx="4" ry="3" fill="#fff" opacity=".18"/>';

        // Filtro labial e lábios.
        $labios = self::espelho('<path d="M97.5 138 L96.5 146" stroke="'.$s.'" stroke-width=".8" fill="none" opacity=".45"/>');
        $labios .= $f
            ? '<path d="M84 150 C90 147 94 145 97 146 Q100 147.5 103 146 C106 145 110 147 116 150 C110 151.5 104 151.6 100 151.2 C96 151.6 90 151.5 84 150 Z" fill="'.$c['labio1'].'"/>'
              .'<path d="M85 150.6 C90 152 110 152 115 150.6 C112 158 106 161 100 161 C94 161 88 158 85 150.6 Z" fill="'.$c['labio2'].'"/>'
            : '<path d="M86 151 C92 148 96 147.5 100 148.6 C104 147.5 108 148 114 151 C108 152.2 92 152.2 86 151 Z" fill="'.$c['labio1'].'"/>'
              .'<path d="M87 151.6 C92 153 108 153 113 151.6 C110 157 105 159 100 159 C95 159 90 157 87 151.6 Z" fill="'.$c['labio2'].'"/>';
        $labios .= '<path d="M84 150.2 C92 152.2 108 152.2 116 150.2" stroke="#7e3a42" stroke-width=".8" fill="none" opacity=".7"/>'
            .'<ellipse cx="100" cy="155.5" rx="6" ry="1.5" fill="#fff" opacity=".25"/>';

        // Cabelo da frente.
        $cabelo = $f
            ? self::espelho('<path d="M100 30 C80 27 60 40 56 66 C53 84 55 100 59 114 C60 94 63 76 72 63 C80 52 90 46 100 44 Z" fill="'.$h.'"/>'
                .'<path d="M96 34 C82 38 68 50 63 70 M90 36 C78 44 70 58 66 78" stroke="'.$c['mecha'].'" stroke-width="1" fill="none" opacity=".6"/>')
            : '<path d="M57 84 C52 44 74 21 100 21 C126 21 148 44 143 84 C140 66 133 54 120 48 C108 43 92 43 80 48 C67 54 60 66 57 84 Z" fill="'.$h.'"/>'
              .self::espelho('<path d="M57.5 84 L58.2 100 L60.6 100 L60.4 85 Z" fill="'.$h.'" opacity=".85"/><path d="M76 30 C70 36 64 46 62 58" stroke="'.$c['mecha'].'" stroke-width="1" fill="none" opacity=".6"/>');

        if ($mus) {
            // Camada de músculos: pele só no nariz, pálpebras, lábios e orelhas, como nas fichas de plano de tratamento.
            $palpebra = '<path d="M72 98 C77 90.5 91 90 96 97 C91 103 77 103.5 72 98 Z" fill="'.$p.'"/>';
            $narizPele = '<path d="M96.5 100 C96 106 94 110 93 114 C91 120 88 126 88.5 132 C90 137 110 137 111.5 132 C112 126 109 120 107 114 C106 110 104 106 103.5 100 Z" fill="'.$p.'"/>';

            return $cabeloAtras.self::pescocoMusculosFrente($f).$orelhas
                .'<path d="'.$rosto.'" fill="'.self::MUSC_BASE.'"/>'.self::musculosFrente().self::volumesMusculos()
                .$narizPele.$nariz.self::espelho($palpebra.$olho).$labios.self::semCosteletas($cabelo);
        }

        return $cabeloAtras.$pescoco.$roupa.$orelhas.$face.self::espelho($olho.$sobrancelha).$nariz.$labios.$cabelo;
    }

    /** Perfil voltado para a esquerda da imagem (lado esquerdo do paciente). */
    private static function perfil(string $sexo, bool $mus): string
    {
        $f = $sexo === 'f';
        $c = self::cores($sexo, false);
        $p = $c['pele'];
        $s = $c['sombra'];
        $h = $c['cabelo'];

        $pescoco = '<path d="M88 182 C92 204 94 226 92 248 L'.($f ? '138' : '144').' 248 C134 222 134 192 140 162 C144 150 146 140 147 128 L118 150 Z" fill="'.$p.'"/>'
            .'<path d="M96 196 C108 206 118 222 122 244" stroke="'.$s.'" stroke-width="1" fill="none" opacity=".5"/>';
        if (! $f) {
            $pescoco .= '<path d="M91 198 Q86 205 91 212" stroke="'.$s.'" stroke-width="1.1" fill="none" opacity=".7"/>';
        }
        $roupa = '<path d="M12 262 C28 244 58 236 90 234 Q112 242 '.($f ? '138' : '144').' 234 C160 236 176 246 188 262 Z" fill="'.$c['roupa'].'"/>';

        // Cabeça de perfil: testa, sobrancelha, nariz, lábios, queixo, mandíbula, nuca.
        $cabeca = $f
            ? 'M112 26 C88 26 72 42 72 64 C72 72 74 78 74 84 C71 87 71 90 72.5 92 C70 102 65 112 60 120 C58 124 60 127.5 64.5 127.5 L69 129 C68 133 69 137 71 139 C69 141 69 144 71.5 146 C69 148.5 69 152 71.5 155 C73 161 73 166 71 172 C70.5 180 76 186 86 188 C98 188 110 182 118 175 L124 158 C132 148 144 138 148 122 C154 100 152 76 146 58 C138 36 126 26 112 26 Z'
            : 'M112 24 C86 24 70 40 70 62 C70 71 72 78 72 84 C68.5 87.5 68.5 91 70.5 93 C68 103 63 113 58 121 C56 125 58 128.5 63 128.5 L68 130 C67 134 68 138 70 140 C68 142 68 145 70.5 147 C68 149.5 68 153 70.5 156 C72 163 72 168 70 175 C69.5 184 76 190 88 191 C102 191 114 184 122 176 L126 160 C134 150 146 140 150 122 C156 100 154 74 148 56 C140 34 127 24 112 24 Z';
        $face = '<path d="'.$cabeca.'" fill="'.$p.'"/>'
            .'<ellipse cx="100" cy="122" rx="10" ry="7" fill="#e08a8a" opacity="'.($f ? '.15' : '.08').'"/>'
            .'<path d="M88 186 C102 186 114 180 120 172" stroke="'.$s.'" stroke-width="1" fill="none" opacity=".45"/>'
            .'<path d="M74 84 C80 90 86 102 92 112" stroke="'.$s.'" stroke-width=".8" fill="none" opacity=".35"/>'
            .'<ellipse cx="88" cy="58" rx="12" ry="14" fill="#fff" opacity=".1"/>';
        if (! $f) {
            $face .= '<path d="M76 160 C78 176 86 188 98 188 C110 186 120 178 124 166 L122 150 C116 166 104 176 92 176 C84 174 80 168 76 160 Z" fill="#3a2e28" opacity=".04"/>';
        }

        $orelha = '<path d="M124 96 C132 89 143 95 143 108 C143 120 137 129 128 129 C126 120 124 108 124 96 Z" fill="'.$p.'"/>'
            .'<path d="M128 100 C134 100 138 108 136 116 C135 120 132 122 130 122" stroke="'.$s.'" stroke-width=".9" fill="none"/>';

        $olho = '<path d="M79.5 92 C83 88 89 88 92 92 C88 94.5 83 94.5 79.5 92 Z" fill="#fbf7f4"/>'
            .'<ellipse cx="83.6" cy="91.6" rx="2" ry="2.7" fill="'.$c['iris'].'"/>'
            .'<path d="M79 92 C82.5 86.5 89.5 86.5 93 91" stroke="#3d2a22" stroke-width="'.($f ? '1.5' : '1.1').'" fill="none" stroke-linecap="round"/>'
            .'<path d="M81 88 C85 85 90 85.5 93 88" stroke="'.$s.'" stroke-width=".7" fill="none" opacity=".8"/>'
            .($f ? '<path d="M79.5 91.5 L77 89.5 M80.5 90 L78.5 87.5" stroke="#3d2a22" stroke-width=".7" stroke-linecap="round"/>' : '')
            .($f
                ? '<path d="M75 82 C81 77.5 91 77 99 80 C91 80 83 81 76 84 Z" fill="'.$h.'"/>'
                : '<path d="M73 82.5 C80 77 92 76.5 100 79.5 L100 82.5 C92 81 82 82 74 85.5 Z" fill="'.$h.'"/>');

        $nariz = '<path d="M71 118 C77 117 80 122 78 127 C76 129 72 129 70 128" stroke="'.$s.'" stroke-width="1" fill="none"/>'
            .'<ellipse cx="73.5" cy="127.2" rx="2.4" ry="1.1" fill="#8d5a48" opacity=".55"/>';

        $boca = '<path d="M71 139 C73.5 139 77 140 80.5 143.5 C77 144.3 73.5 144.3 71.5 144 Z" fill="'.$c['labio1'].'"/>'
            .'<path d="M71.5 146 C74.5 145.5 78 145 80.5 144 C78.5 149.5 75.5 152.5 72 153 Z" fill="'.$c['labio2'].'"/>'
            .'<path d="M80.5 143.8 C82 144.2 83 145 83.5 146" stroke="'.$s.'" stroke-width=".8" fill="none"/>'
            .'<path d="M72.5 158 C75 160 76.5 162 76 164" stroke="'.$s.'" stroke-width=".8" fill="none" opacity=".6"/>';

        $cabelo = $f
            ? '<path d="M74 62 C72 36 92 21 116 21 C145 21 161 48 159 88 C157 132 153 190 157 238 L124 238 C128 204 132 168 130 140 C124 130 119 116 118 100 C116 82 106 68 94 64 C88 62 80 61 74 62 Z" fill="'.$h.'"/>'
              .'<path d="M86 40 C104 30 130 32 146 52 M82 52 C100 42 128 44 148 70 M140 100 C142 140 138 190 140 232" stroke="'.$c['mecha'].'" stroke-width="1" fill="none" opacity=".6"/>'
            : '<path d="M72 62 C70 36 90 19 114 19 C143 19 157 42 155 78 C153 104 148 126 140 144 C136 132 133 118 131 104 C129 92 125 82 118 76 C104 66 88 60 72 62 Z" fill="'.$h.'"/>'
              .'<path d="M117 82 L119.5 102 L122.5 101.5 L121 82 Z" fill="'.$h.'" opacity=".85"/>'
              .'<path d="M86 34 C104 27 126 28 140 42" stroke="'.$c['mecha'].'" stroke-width="1" fill="none" opacity=".6"/>';

        if ($mus) {
            $palpebra = '<path d="M77.5 91.5 C81.5 85.5 90.5 85.5 94.5 91 C90.5 96 81.5 96 77.5 91.5 Z" fill="'.$p.'"/>';
            $narizPele = $f
                ? '<path d="M73 100 C70 108 65 115 60 120 C58 124 60 127.5 64.5 127.5 L69 129 C73 128.5 79 126 79 121 C79 114 77 106 76 100 Z" fill="'.$p.'"/>'
                : '<path d="M71 101 C68 109 63 116 58 121 C56 125 58 128.5 63 128.5 L68 130 C72 129.5 78 127 78 122 C78 115 76 107 75 101 Z" fill="'.$p.'"/>';
            $semSobrancelha = preg_replace('/<path d="M7[35] 8[0-9.]+ C[^"]+" fill="[^"]+"\/>$/', '', $olho);

            // A orelha fica por cima do cabelo (cabelo preso atrás da orelha).
            return self::pescocoMusculosPerfil($f).'<path d="'.$cabeca.'" fill="'.self::MUSC_BASE.'"/>'.self::musculosPerfil()
                .$narizPele.$nariz.$palpebra.$semSobrancelha.$boca.self::semCosteletas($cabelo).$orelha;
        }

        // A orelha fica por cima do cabelo (cabelo preso atrás da orelha).
        return $pescoco.$roupa.$face.$olho.$nariz.$boca.$cabelo.$orelha;
    }

    /** SVG completo (tag <svg> incluída) com pontos numerados e, opcionalmente, as zonas — usado no PDF. */
    public static function svgCompleto(string $vista, string $sexo, bool $musculos, array $pontos, bool $zonas = true, string $conjunto = 'padrao', bool $valores = true): string
    {
        $s = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.self::LARGURA.' '.self::ALTURA.'" class="face">'.self::desenho($vista, $sexo, $musculos);

        if ($zonas) {
            foreach (self::zonas($vista, $conjunto) as [$r, $x, $y]) {
                $s .= '<circle cx="'.$x.'" cy="'.$y.'" r="7" fill="#fff" fill-opacity=".55" stroke="#7a52a3" stroke-opacity=".6" stroke-dasharray="2 2"/>'
                    .'<text x="'.$x.'" y="'.($y + 3).'" font-size="8" text-anchor="middle" fill="#5a3f82" font-weight="700">'.$r.'</text>';
            }
        }

        foreach ($pontos as $p) {
            if (($p['v'] ?? 'f') !== $vista) {
                continue;
            }

            $s .= '<circle cx="'.$p['x'].'" cy="'.$p['y'].'" r="8.5" fill="#c13d5c" stroke="#fff" stroke-width="2"/>'
                .'<text x="'.$p['x'].'" y="'.($p['y'] + 3.4).'" font-size="8.5" text-anchor="middle" fill="#fff" font-weight="800">'.($valores ? Diluicao::formatar((float) $p['u'], 1) : ($p['r'] ?? '')).'</text>';
        }

        return $s.'</svg>';
    }

    /**
     * Tabela por região: unidades do lado D e E somadas dos pontos, mais agulha/cânula escolhida.
     *
     * @return array<int, array{nome: string, d: float, e: float, instr: string}>
     */
    public static function tabela(array $pontos, array $instrumentos = [], string $conjunto = 'padrao'): array
    {
        $linhas = [];

        foreach (self::regioes($conjunto) as $n => $nome) {
            $linhas[$n] = ['nome' => $nome, 'd' => 0.0, 'e' => 0.0, 'c' => 0.0, 'instr' => in_array($instrumentos[$n] ?? '', ['A', 'C'], true) ? $instrumentos[$n] : ''];
        }

        foreach ($pontos as $p) {
            $r = (int) ($p['r'] ?? 0);

            if (! isset($linhas[$r])) {
                continue;
            }

            $central = $conjunto === 'foto' && abs((float) $p['x'] - self::LARGURA / 2) <= self::FAIXA_CENTRAL;
            $lado = $central ? 'C' : self::lado($p['v'] ?? 'f', (float) $p['x']);
            $linhas[$r][strtolower($lado)] += (float) $p['u'];
        }

        return $linhas;
    }
}
