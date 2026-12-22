<?php

namespace App\Domain\Aplicacao\Models;

use App\Domain\Aplicacao\Diluicao;
use App\Domain\Aplicacao\RostoAnatomico;
use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Contas\ContaAtual;
use App\Domain\Estoque\EstoqueFluxo;
use App\Domain\Fichas\Exceptions\FichaTravada;
use App\Domain\Fichas\Models\Ficha;
use App\Domain\Fichas\StatusFicha;
use App\Domain\Pacientes\Models\Paciente;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/** Mapa de aplicação: pontos marcados no rosto com as unidades de cada um, mais produto, lote e diluição. */
class MapaAplicacao extends Model
{
    use PertenceAConta, SoftDeletes;

    public const MAX_PONTOS = 60;

    public const MAX_ETIQUETAS = 4;

    public const MAX_TRACOS = 40;

    public const MAX_FOTOS = 8;

    public const ROTULOS_FOTO = ['antes' => 'Antes', 'depois' => 'Depois', 'outra' => 'Outra'];

    public const UNIDADES = ['U', 'mL', 'frasco'];

    protected $table = 'mapas_aplicacao';

    protected $guarded = ['id', 'conta_id', 'total_unidades'];

    /** Mapas novos são marcados sobre a foto de frente; "vetor" é o desenho antigo. */
    protected $attributes = ['desenho' => 'foto'];

    /** Linhas livres no fim da tabela anatômica. */
    public const LINHAS_LIVRES = 2;

    protected function casts(): array
    {
        return [
            'aplicada_em' => 'date',
            'validade' => 'date',
            'pontos' => 'array',
            'rastreio' => 'array',
            'frasco_unidades' => 'float',
            'diluente_ml' => 'float',
            'total_unidades' => 'float',
            'fotos_etiquetas' => 'array',
            'tracos' => 'array',
            'fotos' => 'array',
            'sessao' => 'integer',
        ];
    }

    /** O mapa e a baixa no estoque gravam juntos, ou nenhum dos dois. */
    public function save(array $options = []): bool
    {
        return DB::transaction(fn () => parent::save($options));
    }

    public function delete(): ?bool
    {
        return DB::transaction(fn () => parent::delete());
    }

    protected static function booted(): void
    {
        static::saving(function (self $mapa) {
            $mapa->garantirFichaAberta();
            $mapa->unidade = in_array($mapa->unidade, self::UNIDADES, true) ? $mapa->unidade : 'U';
            $mapa->desenho = $mapa->desenho === 'vetor' ? 'vetor' : 'foto';

            // Frasco e diluição são da toxina: não acompanham um mapa em mL.
            if ($mapa->unidade === 'mL') {
                $mapa->frasco_unidades = null;
                $mapa->diluente_ml = null;
            }
            // A foto tem sempre a mesma tabela; o desenho antigo guarda o conjunto com que foi marcado.
            $mapa->conjunto_regioes = match (true) {
                $mapa->desenho === 'foto' => 'foto',
                $mapa->conjunto_regioes === 'toxina' => 'toxina',
                default => 'padrao',
            };
            // Mapa novo usa o rosto do sexo do paciente; num mapa já salvo a escolha feita nele é respeitada.
            if (! $mapa->exists) {
                $mapa->sexo = Paciente::withTrashed()->find($mapa->paciente_id)?->sexo ?? $mapa->sexo;
            }

            $mapa->sexo = $mapa->sexo === 'm' ? 'm' : 'f';
            $mapa->pontos = self::sanear($mapa->pontos ?? [], $mapa->conjunto_regioes, $mapa->sexo);
            $mapa->rastreio = self::sanearRastreio($mapa->rastreio, $mapa->conjunto_regioes);
            $mapa->tracos = self::sanearTracos($mapa->tracos);
            $mapa->fotos = self::sanearFotos($mapa->fotos, $mapa->ficha_id);
            $mapa->foto_fundo_path = self::caminhoDaFicha($mapa->foto_fundo_path, $mapa->ficha_id);
            // Em sessões o que se conta são os frascos; os pontos só mostram onde foi.
            $mapa->total_unidades = $mapa->unidade === 'frasco'
                ? (float) ($mapa->rastreio['sessao']['frascos'] ?? 0)
                : collect($mapa->pontos)->sum('u') + collect($mapa->rastreio['extras'] ?? [])->sum('qtd');
        });

        static::deleting(fn (self $mapa) => $mapa->garantirFichaAberta());

        // Anotação, foto ou assinatura não mexem no estoque.
        static::saved(function (self $mapa): void {
            if ($mapa->wasRecentlyCreated || $mapa->wasChanged(['pontos', 'rastreio', 'produto', 'lote', 'unidade', 'aplicada_em', 'total_unidades', 'deleted_at'])) {
                EstoqueFluxo::conferirMapa($mapa);
            }
        });
        static::deleted(fn (self $mapa) => EstoqueFluxo::devolverMapa($mapa));
    }

    /** Aceita só pontos bem formados dentro do desenho, com unidades razoáveis. */
    public static function sanear(mixed $pontos, string $conjunto = 'padrao', string $sexo = 'f'): array
    {
        if (! is_array($pontos)) {
            return [];
        }

        return collect($pontos)->take(self::MAX_PONTOS)->map(function ($p, $i) use ($conjunto, $sexo) {
            if (! is_array($p) || ! is_numeric($p['x'] ?? null) || ! is_numeric($p['y'] ?? null)) {
                return null;
            }

            $x = (float) $p['x'];
            $y = (float) $p['y'];
            $v = $p['v'] ?? null;

            // Mapa antigo (sem vista): desenho único de 100 x 120, agora vista de frente em 200 x 262.
            if (! array_key_exists($v ?? '', RostoAnatomico::VISTAS)) {
                $v = 'f';
                $x *= 2;
                $y *= 2.18;
            }

            $x = round(max(0, min(RostoAnatomico::LARGURA, $x)), 1);
            $y = round(max(0, min(RostoAnatomico::ALTURA, $y)), 1);
            $r = (int) ($p['r'] ?? 0);

            if ($conjunto === 'foto') {
                $v = 'f';
            }

            return [
                'id' => (string) ($p['id'] ?? $i + 1),
                'v' => $v,
                'x' => $x,
                'y' => $y,
                'r' => isset(RostoAnatomico::regioes($conjunto)[$r]) ? $r : RostoAnatomico::regiaoMaisProxima($v, $x, $y, $conjunto, $sexo),
                'u' => round(max(0, min(500, Diluicao::numero($p['u'] ?? 0))), 2),
                'nome' => mb_substr(trim((string) ($p['nome'] ?? '')), 0, 40),
            ];
        })->filter()->values()->all();
    }

    /** Desenho à mão: lista de traços, cada um com pontos [x, y] dentro do rosto. */
    public static function sanearTracos(mixed $tracos): ?array
    {
        if (! is_array($tracos)) {
            return null;
        }

        $limpos = collect($tracos)->take(self::MAX_TRACOS)->map(fn ($t) => collect(is_array($t) ? $t : [])->take(400)
            ->filter(fn ($p) => is_array($p) && is_numeric($p[0] ?? null) && is_numeric($p[1] ?? null))
            ->map(fn ($p) => [round(max(0, min(RostoAnatomico::LARGURA, (float) $p[0])), 1), round(max(0, min(RostoAnatomico::ALTURA, (float) $p[1])), 1)])
            ->values()->all())
            ->filter(fn (array $t) => count($t) > 1)->values()->all();

        return $limpos ?: null;
    }

    /** Fotos do procedimento: só caminhos guardados para esta ficha, com rótulo antes/depois. */
    public static function sanearFotos(mixed $fotos, ?int $fichaId): ?array
    {
        $limpas = collect(is_array($fotos) ? $fotos : [])->take(self::MAX_FOTOS)
            ->map(fn ($f) => is_array($f) && ($p = self::caminhoDaFicha($f['p'] ?? null, $fichaId))
                ? ['p' => $p, 'rotulo' => array_key_exists($f['rotulo'] ?? '', self::ROTULOS_FOTO) ? $f['rotulo'] : 'outra']
                : null)
            ->filter()->values()->all();

        return $limpas ?: null;
    }

    /** Caminho de imagem aceito só se estiver na pasta desta ficha (impede apontar para arquivo de outro paciente). */
    public static function caminhoDaFicha(mixed $caminho, ?int $fichaId): ?string
    {
        $c = is_string($caminho) ? $caminho : '';
        $conta = app(ContaAtual::class)->id();

        return $fichaId && $conta && preg_match('#^mapas/'.$conta.'/'.$fichaId.'/[A-Za-z0-9]{40}\.jpg$#', $c) ? $c : null;
    }

    /** Etiquetas (até 4 produtos com lote e validade), agulha/cânula e plano por região, e dados da sessão. */
    public static function sanearRastreio(mixed $r, string $conjunto = 'padrao'): array
    {
        $r = is_array($r) ? $r : [];
        $texto = fn ($v, int $max) => mb_substr(trim((string) $v), 0, $max);

        $etiquetas = collect($r['etiquetas'] ?? [])->filter(fn ($e) => is_array($e))->take(self::MAX_ETIQUETAS)->map(fn ($e) => [
            'produto' => $texto($e['produto'] ?? '', 80),
            'lote' => $texto($e['lote'] ?? '', 40),
            'validade' => $texto($e['validade'] ?? '', 7),
        ])->values()->all();

        $instr = collect(is_array($r['instr'] ?? null) ? $r['instr'] : [])
            ->filter(fn ($v, $k) => isset(RostoAnatomico::regioes($conjunto)[(int) $k]) && in_array($v, ['A', 'C'], true))
            ->mapWithKeys(fn ($v, $k) => [(int) $k => $v])->all();

        $saida = ['etiquetas' => $etiquetas, 'instr' => $instr];

        // Só existe quando a tela mandou: sem isso vale o que o modelo da ficha pede.
        if (($r['mostrar'] ?? null) !== null) {
            $saida['mostrar'] = (bool) $r['mostrar'];
        }

        $plano = collect(is_array($r['plano'] ?? null) ? $r['plano'] : [])
            ->filter(fn ($v, $k) => isset(RostoAnatomico::regioes($conjunto)[(int) $k]) && is_string($v) && trim($v) !== '')
            ->mapWithKeys(fn ($v, $k) => [(int) $k => $texto($v, 60)])->all();

        if ($plano) {
            $saida['plano'] = $plano;
        }

        $produtos = collect(is_array($r['produtos'] ?? null) ? $r['produtos'] : [])
            ->filter(fn ($v, $k) => isset(RostoAnatomico::regioes($conjunto)[(int) $k]) && is_string($v) && trim($v) !== '')
            ->mapWithKeys(fn ($v, $k) => [(int) $k => $texto($v, 80)])->all();

        if ($produtos) {
            $saida['produtos'] = $produtos;
        }

        if (is_array($r['extras'] ?? null)) {
            $livres = array_values($r['extras']);
            $saida['extras'] = array_map(function (int $i) use ($livres, $texto) {
                $e = is_array($livres[$i] ?? null) ? $livres[$i] : [];

                return [
                    'nome' => $texto($e['nome'] ?? '', 60),
                    'produto' => $texto($e['produto'] ?? '', 80),
                    'qtd' => (float) round(max(0, min(500, Diluicao::numero($e['qtd'] ?? 0))), 2),
                    'plano' => $texto($e['plano'] ?? '', 60),
                    'instr' => in_array($e['instr'] ?? '', ['A', 'C'], true) ? $e['instr'] : '',
                ];
            }, range(0, self::LINHAS_LIVRES - 1));
        }

        if (is_array($r['sessao'] ?? null)) {
            $saida['sessao'] = [
                'regiao' => $texto($r['sessao']['regiao'] ?? '', 120),
                'frascos' => (float) round(max(0, min(50, Diluicao::numero($r['sessao']['frascos'] ?? 0))), 2),
            ];
        }

        return $saida;
    }

    /** Mapa ligado a uma ficha só muda enquanto o consentimento vale e ela não foi finalizada. */
    private function garantirFichaAberta(): void
    {
        foreach (array_unique(array_filter([$this->getOriginal('ficha_id'), $this->ficha_id])) as $id) {
            $ficha = Ficha::find($id);

            if (! $ficha || $ficha->status !== StatusFicha::Assinada || (int) $ficha->paciente_id !== (int) $this->paciente_id) {
                throw new FichaTravada('A aplicação só pode ser registrada em ficha assinada e ainda não finalizada.');
            }
        }
    }

    /** O grupo de rastreio (etiquetas) vale para este mapa? Desligar esconde, sem apagar o que foi digitado. */
    public function usaRastreio(?array $copia = null): bool
    {
        $copia ??= $this->ficha_id ? $this->ficha()->withTrashed()->first()?->copia_modelo : null;

        return (bool) ($this->rastreio['mostrar'] ?? $copia['usa_rastreio'] ?? true);
    }

    public function totalFormatado(): string
    {
        $n = Diluicao::formatar((float) $this->total_unidades);

        return match ($this->unidade) {
            'mL' => $n.' mL',
            'frasco' => $n.((float) $this->total_unidades === 1.0 ? ' frasco' : ' frascos'),
            default => $n.' U',
        };
    }

    public function ficha(): BelongsTo
    {
        return $this->belongsTo(Ficha::class);
    }

    public function diluicao(): ?Diluicao
    {
        return Diluicao::tente($this->frasco_unidades, $this->diluente_ml);
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class)->withTrashed();
    }

    public function atendimento(): BelongsTo
    {
        return $this->belongsTo(Atendimento::class);
    }

    public function profissional(): BelongsTo
    {
        return $this->belongsTo(User::class, 'profissional_id');
    }
}
