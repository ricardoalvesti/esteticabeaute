<?php

namespace App\Domain\Mensagens\Models;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use App\Domain\Pacientes\Models\Paciente;
use Illuminate\Database\Eloquent\Model;

/** Mensagem pronta para o WhatsApp (confirmação, pós-procedimento, retorno...). Abre no wa.me; nada é enviado sozinho. */
class MensagemPronta extends Model
{
    use PertenceAConta;

    protected $table = 'mensagens_prontas';

    protected $guarded = ['id', 'conta_id'];

    protected $attributes = ['tipo' => 'livre', 'ativo' => true];

    public const TIPOS = [
        'confirmacao' => 'Confirmação de atendimento',
        'pos' => 'Pós-procedimento',
        'retorno' => 'Retorno',
        'livre' => 'Outra',
    ];

    /** Variáveis aceitas no texto. */
    public const VARIAVEIS = ['{paciente}', '{data}', '{hora}', '{procedimento}', '{profissional}', '{clinica}'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $m) {
            $m->tipo = array_key_exists($m->tipo, self::TIPOS) ? $m->tipo : 'livre';
            $m->texto = mb_substr(trim((string) $m->texto), 0, 1500);
        });
    }

    /** Texto com as variáveis trocadas. Sem atendimento, data, hora e procedimento ficam vazios. */
    public function montar(Paciente $paciente, ?Atendimento $atendimento = null, ?Conta $conta = null): string
    {
        $conta ??= Conta::find(app(ContaAtual::class)->id());

        $texto = strtr($this->texto, [
            '{paciente}' => str($paciente->nome)->before(' ')->toString(),
            '{data}' => $atendimento?->data_hora?->format('d/m') ?? '',
            '{hora}' => $atendimento?->data_hora?->format('H:i') ?? '',
            '{procedimento}' => $atendimento?->procedimento?->nome ?? '',
            '{profissional}' => $atendimento?->profissional?->name ?? '',
            '{clinica}' => $conta?->nome ?? '',
        ]);

        return trim((string) preg_replace('/[ \t]{2,}/', ' ', $texto));
    }

    /** Link do WhatsApp com o texto pronto, ou null se o paciente não tem celular. */
    public function link(Paciente $paciente, ?Atendimento $atendimento = null): ?string
    {
        $numero = $paciente->telefoneWhatsapp();

        return $numero ? "https://wa.me/{$numero}?text=".rawurlencode($this->montar($paciente, $atendimento)) : null;
    }

    /** Primeira mensagem ativa de um tipo (usada nos lembretes). */
    public static function doTipo(string $tipo): ?self
    {
        return self::query()->where('ativo', true)->where('tipo', $tipo)->orderBy('id')->first();
    }
}
