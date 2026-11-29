<?php

namespace App\Domain\Aplicacao;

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

    private const ZONAS_FRENTE = [[1, 100, 50], [2, 100, 86], [3, 66, 66], [3, 134, 66], [4, 66, 102], [4, 134, 102], [5, 84, 114], [5, 116, 114], [6, 72, 128], [6, 128, 128], [7, 100, 122], [8, 100, 154], [9, 86, 142], [9, 114, 142], [10, 100, 168], [11, 100, 180], [12, 64, 160], [12, 136, 160], [13, 100, 198], [14, 100, 226]];

    private const ZONAS_PERFIL = [[1, 92, 46], [2, 76, 84], [3, 118, 64], [4, 96, 96], [5, 84, 108], [6, 102, 120], [9, 78, 138], [8, 74, 148], [10, 76, 168], [11, 80, 184], [12, 118, 168], [13, 96, 198], [14, 112, 224]];

    /** Zonas de uma vista: lista de [região, x, y]. A vista do lado direito é o perfil espelhado. */
    public static function zonas(string $vista): array
    {
        if ($vista === 'f') {
            return self::ZONAS_FRENTE;
        }

        return array_map(fn ($z) => [$z[0], $vista === 'd' ? self::LARGURA - $z[1] : $z[1], $z[2]], self::ZONAS_PERFIL);
    }

    public static function regiaoMaisProxima(string $vista, float $x, float $y): int
    {
        $melhor = 1;
        $menor = PHP_FLOAT_MAX;

        foreach (self::zonas($vista) as [$r, $zx, $zy]) {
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

    private static function frente(string $sexo, bool $mus): string
    {
        $f = $sexo === 'f';
        $pele = $mus ? '#e9a99a' : ($f ? '#f1cdb9' : '#e6bda2');
        $cab = $f ? '#3a2a26' : '#2c2522';

        $cabeloAtras = $f ? '<path d="M52 92C36 32 68 8 100 10C132 8 164 32 148 92C158 140 152 205 142 238L124 238C136 190 140 140 142 100L58 100C60 140 64 190 76 238L58 238C48 205 42 140 52 92Z" fill="'.$cab.'"/>' : '';
        $pescoco = $f ? '<path d="M82 176L78 236L122 236L118 176Z" fill="'.$pele.'"/>' : '<path d="M76 172L68 236L132 236L124 172Z" fill="'.$pele.'"/>';
        $ombros = $f
            ? '<path d="M14 262C34 240 62 232 80 232L120 232C138 232 166 240 186 262Z" fill="'.($mus ? '#d98c7d' : '#e8dfe3').'"/>'
            : '<path d="M6 262C26 238 56 230 76 230L124 230C144 230 174 238 194 262Z" fill="'.($mus ? '#d98c7d' : '#d5dde6').'"/>';
        $rosto = $f
            ? 'M100 28C66 28 56 60 58 98C60 140 74 176 100 186C126 176 140 140 142 98C144 60 134 28 100 28Z'
            : 'M100 28C68 28 58 60 58 98C58 138 66 170 84 184L100 190L116 184C134 170 142 138 142 98C142 60 132 28 100 28Z';
        $orelhas = '<path d="M58 98C47 94 44 118 58 126Z" fill="'.$pele.'" stroke="#00000020"/><path d="M142 98C153 94 156 118 142 126Z" fill="'.$pele.'" stroke="#00000020"/>';
        $cabelo = $f
            ? '<path d="M56 78C60 42 86 28 100 30C114 28 140 42 144 78C132 56 114 46 100 46C86 46 68 56 56 78Z" fill="'.$cab.'"/>'
            : '<path d="M54 84C48 30 78 12 100 12C122 12 152 30 146 84C142 58 128 46 100 46C72 46 58 58 54 84Z" fill="'.$cab.'"/><path d="M58 90L60 112L64 100Z M142 90L140 112L136 100Z" fill="'.$cab.'"/>';
        $olhos = '<path d="M72 98Q84 90 96 98Q84 105 72 98Z" fill="#fff" stroke="#6b5148" stroke-width=".8"/><circle cx="84" cy="98" r="3.6" fill="#4a3329"/><path d="M104 98Q116 90 128 98Q116 105 104 98Z" fill="#fff" stroke="#6b5148" stroke-width=".8"/><circle cx="116" cy="98" r="3.6" fill="#4a3329"/>';
        $sobrancelhas = $f
            ? '<path d="M70 87Q84 79 97 86M103 86Q116 79 130 87" stroke="'.$cab.'" stroke-width="2.4" fill="none" stroke-linecap="round"/>'
            : '<path d="M70 88Q84 81 97 86M103 86Q116 81 130 88" stroke="'.$cab.'" stroke-width="3.6" fill="none" stroke-linecap="round"/>';
        $nariz = '<path d="M100 100C99 114 96 124 93 130Q100 137 107 130C104 124 101 114 100 100" stroke="#a97c69" stroke-width="1.3" fill="none"/>';
        $labios = $f
            ? '<path d="M85 152Q93 145 100 149Q107 145 115 152Q100 157 85 152Z" fill="#c8566f"/><path d="M85 152Q100 170 115 152Q100 158 85 152Z" fill="#d9778c"/>'
            : '<path d="M87 153Q94 148 100 150Q106 148 113 153Q100 157 87 153Z" fill="#b9706a"/><path d="M87 153Q100 165 113 153Q100 158 87 153Z" fill="#c8837a"/>';
        $barba = $f ? '' : '<path d="M70 168Q100 196 130 168" stroke="#00000012" stroke-width="6" fill="none"/>';
        $musculatura = $mus ? '<g fill="none" stroke="#a63d35" stroke-opacity=".6" stroke-width="1.1"><path d="M62 60Q100 44 138 60M64 70Q100 55 136 70M66 80Q100 66 134 80"/><ellipse cx="84" cy="98" rx="17" ry="11"/><ellipse cx="116" cy="98" rx="17" ry="11"/><path d="M76 118L66 146M124 118L134 146M84 124L78 150M116 124L122 150"/><ellipse cx="100" cy="152" rx="20" ry="10"/><path d="M64 120C60 150 70 176 84 184M136 120C140 150 130 176 116 184"/><path d="M86 188Q100 196 114 188M84 200L84 232M100 200L100 232M116 200L116 232"/><path d="M84 112L100 118L116 112"/></g>' : '';

        return $cabeloAtras.$pescoco.$ombros.'<path d="'.$rosto.'" fill="'.$pele.'"/>'.$orelhas.$musculatura.$olhos.$sobrancelhas.$nariz.$labios.$barba.$cabelo;
    }

    /** Perfil voltado para a esquerda da imagem (lado esquerdo do paciente). */
    private static function perfil(string $sexo, bool $mus): string
    {
        $f = $sexo === 'f';
        $pele = $mus ? '#e9a99a' : ($f ? '#f1cdb9' : '#e6bda2');
        $cab = $f ? '#3a2a26' : '#2c2522';

        $cabeloAtras = $f ? '<path d="M112 22C146 20 166 60 150 128C146 170 138 214 134 236L110 236C124 190 128 150 128 124Z" fill="'.$cab.'"/>' : '';
        $pescoco = '<path d="M92 190L96 246L'.($f ? 132 : 140).' 246L'.($f ? 126 : 134).' 170Z" fill="'.$pele.'"/>';
        $ombros = '<path d="M16 262C34 242 66 234 96 232L'.($f ? 130 : 138).' 232C152 234 170 244 186 262Z" fill="'.($mus ? '#d98c7d' : ($f ? '#e8dfe3' : '#d5dde6')).'"/>';
        $cabeca = 'M112 28C82 28 66 56 70 82L60 112Q56 120 66 122L69 126Q65 136 70 140Q63 146 69 150Q65 154 70 158Q72 168 76 172Q70 180 78 190L92 196L118 178L126 128C150 104 148 40 112 28Z';
        $cabelo = $f
            ? '<path d="M112 24C84 24 68 48 70 70C80 52 100 44 118 46C134 52 142 70 146 96C154 60 140 26 112 24Z" fill="'.$cab.'"/>'
            : '<path d="M112 22C82 22 66 46 68 70C80 54 100 46 118 48C136 54 144 76 148 100C156 60 140 24 112 22Z" fill="'.$cab.'"/>';
        $orelha = '<path d="M124 100C136 98 140 120 130 128C126 122 124 110 124 100Z" fill="'.$pele.'" stroke="#00000022"/>';
        $olho = '<path d="M80 88Q88 82 94 88Q88 93 80 88Z" fill="#fff" stroke="#6b5148" stroke-width=".8"/><circle cx="86" cy="88" r="2.8" fill="#4a3329"/><path d="M78 80Q88 74 98 80" stroke="'.$cab.'" stroke-width="'.($f ? '2.4' : '3.6').'" fill="none" stroke-linecap="round"/>';
        $boca = '<path d="M70 146Q74 148 82 146" stroke="'.($f ? '#c8566f' : '#b9706a').'" stroke-width="2.6" fill="none" stroke-linecap="round"/><path d="M70 152Q76 156 82 152" stroke="'.($f ? '#d9778c' : '#c8837a').'" stroke-width="2.6" fill="none" stroke-linecap="round"/>';
        $musculatura = $mus ? '<g fill="none" stroke="#a63d35" stroke-opacity=".6" stroke-width="1.1"><path d="M84 40Q110 34 134 54M84 52Q112 46 138 68"/><ellipse cx="88" cy="88" rx="12" ry="9"/><path d="M88 108L112 138M90 118L116 146"/><ellipse cx="76" cy="150" rx="8" ry="6"/><path d="M110 122C126 130 122 166 100 180M118 124C134 140 126 172 106 186"/><path d="M96 196L108 238M112 190L122 238"/></g>' : '';

        return $cabeloAtras.$pescoco.$ombros.'<path d="'.$cabeca.'" fill="'.$pele.'"/>'.$orelha.$musculatura.$olho.$boca.$cabelo;
    }

    /** SVG completo (tag <svg> incluída) com pontos numerados e, opcionalmente, as zonas — usado no PDF. */
    public static function svgCompleto(string $vista, string $sexo, bool $musculos, array $pontos, bool $zonas = true): string
    {
        $s = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.self::LARGURA.' '.self::ALTURA.'" class="face">'.self::desenho($vista, $sexo, $musculos);

        if ($zonas) {
            foreach (self::zonas($vista) as [$r, $x, $y]) {
                $s .= '<circle cx="'.$x.'" cy="'.$y.'" r="7" fill="#fff" fill-opacity=".55" stroke="#7a52a3" stroke-opacity=".6" stroke-dasharray="2 2"/>'
                    .'<text x="'.$x.'" y="'.($y + 3).'" font-size="8" text-anchor="middle" fill="#5a3f82" font-weight="700">'.$r.'</text>';
            }
        }

        foreach ($pontos as $p) {
            if (($p['v'] ?? 'f') !== $vista) {
                continue;
            }

            $s .= '<circle cx="'.$p['x'].'" cy="'.$p['y'].'" r="8.5" fill="#c13d5c" stroke="#fff" stroke-width="2"/>'
                .'<text x="'.$p['x'].'" y="'.($p['y'] + 3.4).'" font-size="8.5" text-anchor="middle" fill="#fff" font-weight="800">'.Diluicao::formatar((float) $p['u'], 1).'</text>';
        }

        return $s.'</svg>';
    }

    /**
     * Tabela por região: unidades do lado D e E somadas dos pontos, mais agulha/cânula escolhida.
     *
     * @return array<int, array{nome: string, d: float, e: float, instr: string}>
     */
    public static function tabela(array $pontos, array $instrumentos = []): array
    {
        $linhas = [];

        foreach (self::REGIOES as $n => $nome) {
            $linhas[$n] = ['nome' => $nome, 'd' => 0.0, 'e' => 0.0, 'instr' => in_array($instrumentos[$n] ?? '', ['A', 'C'], true) ? $instrumentos[$n] : ''];
        }

        foreach ($pontos as $p) {
            $r = (int) ($p['r'] ?? 0);

            if (! isset($linhas[$r])) {
                continue;
            }

            $lado = self::lado($p['v'] ?? 'f', (float) $p['x']);
            $linhas[$r][strtolower($lado)] += (float) $p['u'];
        }

        return $linhas;
    }
}
