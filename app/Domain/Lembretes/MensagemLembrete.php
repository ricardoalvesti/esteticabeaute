<?php

namespace App\Domain\Lembretes;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Contas\Models\Conta;
use App\Domain\Mensagens\Models\MensagemPronta;

/** Textos curtos e acolhedores. Não levam dados de saúde: só nome, clínica, procedimento e data. */
class MensagemLembrete
{
    public static function sessao(Conta $conta, Atendimento $a): string
    {
        // A clínica pode ter a própria mensagem de confirmação.
        if ($pronta = MensagemPronta::doTipo('confirmacao')) {
            return $pronta->montar($a->paciente, $a, $conta);
        }

        $nome = self::primeiroNome($a->paciente->nome);
        $o_que = $a->procedimento?->nome ? ' ('.$a->procedimento->nome.')' : '';

        return "Olá, {$nome}! Passando para lembrar do seu atendimento{$o_que} na {$conta->nome}, "
            .'em '.$a->data_hora->format('d/m').' às '.$a->data_hora->format('H:i').'. '
            .'Se precisar remarcar, é só responder esta mensagem. Até lá!';
    }

    public static function retorno(Conta $conta, Atendimento $a): string
    {
        if ($pronta = MensagemPronta::doTipo('retorno')) {
            return $pronta->montar($a->paciente, $a, $conta);
        }

        $nome = self::primeiroNome($a->paciente->nome);
        $o_que = $a->acompanhamento?->protocolo?->nome ?? $a->procedimento?->nome;
        $de = $o_que ? ' de '.$o_que : '';

        return "Olá, {$nome}! Está chegando a hora do seu retorno{$de} na {$conta->nome}. "
            .'Quer que eu veja um horário para você? É só responder esta mensagem.';
    }

    private static function primeiroNome(string $nome): string
    {
        return str($nome)->before(' ')->toString();
    }
}
