<?php

namespace App\Domain\Fichas;

use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use App\Domain\Fichas\Models\FichaModelo;
use App\Domain\Procedimentos\Models\Procedimento;

/**
 * Os três modelos que toda clínica recebe. Os textos ficam em resources/fichas/termos.
 * A origem do conteúdo está registrada apenas na documentação interna (docs/modelos).
 */
class ModelosPadrao
{
    /** Trecho do nome do procedimento que liga automaticamente a cada modelo. */
    private const PALAVRAS = ['toxina' => 'toxina', 'acido_hialuronico' => 'hialur', 'bioestimulador' => 'bioestim'];

    public static function criarPara(Conta $conta): void
    {
        app(ContaAtual::class)->comoConta($conta, function () {
            foreach (self::definicoes() as $chave => $dados) {
                $modelo = FichaModelo::firstOrCreate(['chave' => $chave], $dados);

                Procedimento::query()
                    ->whereNull('ficha_modelo_id')
                    ->where('nome', 'ilike', '%'.self::PALAVRAS[$chave].'%')
                    ->update(['ficha_modelo_id' => $modelo->id]);
            }
        });
    }

    /** @return array<string, array<string, mixed>> */
    public static function definicoes(): array
    {
        $comum = [
            'termo_imagem' => self::texto('imagem'),
            'termo_profissional' => self::texto('profissional'),
            'termo_revogacao' => self::texto('revogacao'),
            'produtos' => [],
        ];

        return [
            'toxina' => $comum + [
                'nome' => 'Toxina botulínica',
                'tipo_plano' => TipoPlano::Unidades,
                'conjunto_regioes' => 'toxina',
                'perguntas' => self::perguntas([
                    self::simNao('neuromuscular', 'Tem doença neuromuscular?', true),
                    self::simNao('aminoglicosideo', 'Está usando antibiótico aminoglicosídeo?', true),
                ]),
                'opcoes' => [],
                'termo_paciente' => self::texto('toxina-paciente'),
                'termo_produto' => self::texto('produto'),
            ],
            'acido_hialuronico' => $comum + [
                'nome' => 'Ácido hialurônico',
                'tipo_plano' => TipoPlano::Volume,
                'perguntas' => self::perguntas([
                    self::simNao('alergia_ah', 'Tem alergia a ácido hialurônico?', true),
                    self::simNao('alergia_anestesico', 'Tem alergia a anestésico local?', true),
                ]),
                'opcoes' => [],
                'termo_paciente' => self::texto('acido-hialuronico-paciente'),
                'termo_produto' => self::texto('produto'),
            ],
            'bioestimulador' => $comum + [
                'nome' => 'Bioestimulador',
                'tipo_plano' => TipoPlano::Sessoes,
                'sessoes_padrao' => 3,
                'perguntas' => self::perguntas([
                    self::simNao('alergia_bio', 'Tem alergia a ácido poli-L-láctico ou hidroxiapatita de cálcio?', true),
                    self::simNao('queloide', 'Tem tendência a queloide ou cicatriz grossa?', true),
                    self::simNao('autoinflamatoria', 'Tem doença autoinflamatória?', true),
                ]),
                'opcoes' => [
                    ['nome' => 'Ácido poli-L-láctico (PLLA)', 'descricao' => 'Aplicação de ácido poli-L-láctico (uma substância sintética biocompatível e biodegradável que estimula a produção de colágeno).'],
                    ['nome' => 'Hidroxiapatita de cálcio (CaHA)', 'descricao' => 'Aplicação da hidroxiapatita de cálcio (uma substância biocompatível e biodegradável que estimula a produção de colágeno).'],
                ],
                'termo_paciente' => self::texto('bioestimulador-paciente'),
                'termo_produto' => null,
            ],
        ];
    }

    private static function texto(string $nome): string
    {
        return trim((string) file_get_contents(resource_path("fichas/termos/{$nome}.md")));
    }

    /** Perguntas comuns, com as específicas do procedimento depois de "infeccao". */
    private static function perguntas(array $especificas): array
    {
        return [
            self::simNao('gestante', 'Está grávida ou amamentando?', true),
            self::simNao('autoimune', 'Tem doença autoimune ou reumática?', true),
            self::simNao('hemorragia', 'Usa anticoagulante, AAS/aspirina, vitamina E acima de 400 mg/dia ou Ginkgo biloba?', true),
            self::simNao('infeccao', 'Tem infecção ou lesão na área a tratar?', true),
            ...$especificas,
            self::simNao('reacao', 'Já teve reação em um procedimento estético?', true),
            self::simNao('fez_antes', 'Já fez este procedimento? Quando e com qual produto?'),
            self::simNao('doencas', 'Tem alguma doença em tratamento?'),
            self::simNao('cirurgias', 'Já fez cirurgias?'),
            self::simNao('fuma', 'Você fuma?'),
            self::simNao('sol', 'Toma sol com frequência?'),
            self::textoLivre('alergias', 'Alergias', 'alergias'),
            self::textoLivre('medicamentos', 'Medicamentos em uso', 'medicamentos'),
            self::textoLivre('queixa', 'Queixa principal e o que espera do resultado'),
        ];
    }

    private static function simNao(string $id, string $texto, bool $alerta = false): array
    {
        return ['id' => $id, 'texto' => $texto, 'tipo' => 'sim_nao', 'alerta' => $alerta, 'origem' => null];
    }

    private static function textoLivre(string $id, string $texto, ?string $origem = null): array
    {
        return ['id' => $id, 'texto' => $texto, 'tipo' => 'texto', 'alerta' => false, 'origem' => $origem];
    }
}
