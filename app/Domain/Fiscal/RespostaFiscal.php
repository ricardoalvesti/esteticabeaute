<?php

namespace App\Domain\Fiscal;

/** O que o emissor respondeu. Em `consultar`, Pendente quer dizer "nunca chegou" e Enviando, "ainda processando". */
final class RespostaFiscal
{
    public function __construct(
        public readonly SituacaoNota $situacao,
        public readonly ?string $chaveAcesso = null,
        public readonly ?string $protocolo = null,
        public readonly ?string $motivo = null,
        public readonly ?string $xml = null,
    ) {}
}
