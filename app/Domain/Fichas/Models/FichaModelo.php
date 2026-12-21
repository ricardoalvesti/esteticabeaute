<?php

namespace App\Domain\Fichas\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Fichas\TipoPlano;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Domain\Produtos\Models\Produto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

/** Modelo de ficha: perguntas, plano de tratamento e textos que a clínica pode ajustar. */
class FichaModelo extends Model
{
    use PertenceAConta;

    /** Campos que formam o conteúdo da ficha: são copiados para cada ficha criada. */
    public const CONTEUDO = [
        'nome', 'tipo_plano', 'conjunto_regioes', 'sessoes_padrao', 'perguntas', 'opcoes', 'produtos', 'usa_rastreio',
        'instrumento', 'mapa_fundo', 'permite_desenho', 'permite_fotos', 'usa_mapa',
        'termo_paciente', 'termo_produto', 'termo_imagem', 'termo_profissional', 'termo_revogacao',
    ];

    protected $table = 'ficha_modelos';

    protected $guarded = ['id', 'conta_id'];

    protected $attributes = [
        'conjunto_regioes' => 'padrao',
        'sessoes_padrao' => 3,
        'versao' => 1,
        'ativo' => true,
        'usa_rastreio' => true,
        'instrumento' => 'ambos',
        'mapa_fundo' => 'clinica',
        'permite_desenho' => false,
        'permite_fotos' => false,
        'usa_mapa' => true,
    ];

    public const INSTRUMENTOS = ['agulha' => 'Agulha', 'canula' => 'Cânula', 'ambos' => 'Ambos'];

    public const FUNDOS = ['clinica' => 'Rosto padrão da clínica', 'vetor' => 'Desenho', 'paciente' => 'Foto do paciente'];

    protected static function booted(): void
    {
        static::saving(function (self $modelo) {
            $modelo->perguntas = self::sanearPerguntas($modelo->perguntas ?? []);
            $modelo->opcoes = collect($modelo->opcoes ?? [])->filter(fn ($o) => is_array($o) && filled($o['nome'] ?? null))
                ->map(fn ($o) => ['nome' => trim((string) $o['nome']), 'descricao' => trim((string) ($o['descricao'] ?? ''))])->values()->all();
            $modelo->instrumento = array_key_exists($modelo->instrumento, self::INSTRUMENTOS) ? $modelo->instrumento : 'ambos';
            $modelo->mapa_fundo = array_key_exists($modelo->mapa_fundo, self::FUNDOS) ? $modelo->mapa_fundo : 'clinica';
            $modelo->termo_revogacao = filled($modelo->termo_revogacao) ? $modelo->termo_revogacao : null;
            $modelo->produtos = array_values(array_filter(array_map(fn ($p) => trim((string) $p), $modelo->produtos ?? [])));

            // Migrações antigas criam os modelos padrão antes das colunas novas existirem: grava só o que a tabela tem.
            $colunas = array_flip(Schema::getColumnListing($modelo->getTable()));
            $modelo->setRawAttributes(array_intersect_key($modelo->getAttributes(), $colunas));

            // A versão sobe só quando o conteúdo da ficha muda.
            if ($modelo->exists && $modelo->isDirty(self::CONTEUDO)) {
                $modelo->versao++;
            }
        });
    }

    /** Formato fixo, com um código único e estável por pergunta (é ele que liga a resposta à pergunta). */
    public static function sanearPerguntas(array $perguntas): array
    {
        $usados = [];

        return collect($perguntas)->filter(fn ($p) => is_array($p) && trim((string) ($p['texto'] ?? '')) !== '')
            ->map(function (array $p) use (&$usados) {
                $id = (string) ($p['id'] ?? '');

                if ($id === '' || ! preg_match('/^[a-z0-9_]{1,40}$/i', $id) || isset($usados[$id])) {
                    $id = 'p_'.strtolower(str()->random(8));
                }

                $usados[$id] = true;
                $tipo = ($p['tipo'] ?? '') === 'texto' ? 'texto' : 'sim_nao';

                return [
                    'id' => $id,
                    'texto' => mb_substr(trim((string) $p['texto']), 0, 200),
                    'tipo' => $tipo,
                    'alerta' => $tipo === 'sim_nao' && ! empty($p['alerta']),
                    'origem' => in_array($p['origem'] ?? null, ['alergias', 'medicamentos'], true) ? $p['origem'] : null,
                ];
            })->values()->all();
    }

    protected function casts(): array
    {
        return [
            'tipo_plano' => TipoPlano::class,
            'perguntas' => 'array',
            'opcoes' => 'array',
            'produtos' => 'array',
            'sessoes_padrao' => 'integer',
            'versao' => 'integer',
            'ativo' => 'boolean',
            'usa_rastreio' => 'boolean',
            'permite_desenho' => 'boolean',
            'permite_fotos' => 'boolean',
            'usa_mapa' => 'boolean',
        ];
    }

    /** Retrato do modelo, guardado na ficha para que mudanças futuras não a alterem. */
    public function copia(): array
    {
        $copia = [];

        foreach (self::CONTEUDO as $campo) {
            $copia[$campo] = $campo === 'tipo_plano' ? $this->tipo_plano->value : $this->{$campo};
        }

        return $copia + ['versao' => $this->versao];
    }

    /** Produtos sugeridos numa ficha: os escolhidos no modelo ou, sem eles, o cadastro da mesma unidade. */
    public static function produtosSugeridos(array $copia): array
    {
        if (filled($copia['produtos'] ?? null)) {
            return $copia['produtos'];
        }

        return match (TipoPlano::tryFrom((string) ($copia['tipo_plano'] ?? ''))) {
            TipoPlano::Unidades => Produto::sugestoes('U'),
            TipoPlano::Volume => Produto::sugestoes('mL'),
            default => Produto::sugestoes(),
        };
    }

    public function procedimentos(): HasMany
    {
        return $this->hasMany(Procedimento::class);
    }

    public function fichas(): HasMany
    {
        return $this->hasMany(Ficha::class);
    }
}
