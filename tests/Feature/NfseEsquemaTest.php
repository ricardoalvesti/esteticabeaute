<?php

use App\Domain\Fiscal\Certificado;
use Illuminate\Support\Facades\Process;

it('o XSD oficial carrega e recusa uma DPS incompleta', function () {
    libxml_use_internal_errors(true);
    libxml_clear_errors();
    $xml = new DOMDocument;
    $xml->loadXML('<DPS xmlns="http://www.sped.fazenda.gov.br/nfse" versao="1.02"><infDPS Id="x"/></DPS>');

    expect($xml->schemaValidate(resource_path('nfse/1.02/DPS_v1.02.xsd')))->toBeFalse()
        ->and(collect(libxml_get_errors())->pluck('message')->join(' '))->toContain('tpAmb');
    libxml_use_internal_errors(false);
});

it('abre certificado A1 em formato antigo (RC2/3DES)', function () {
    $pasta = sys_get_temp_dir().'/a1-'.bin2hex(random_bytes(6));
    mkdir($pasta);
    Process::path($pasta)->run('openssl req -x509 -newkey rsa:2048 -nodes -keyout k.pem -out c.pem -days 5 -subj "/CN=CLINICA ANTIGA:12345678000195"')->throw();
    Process::path($pasta)->run('openssl pkcs12 -legacy -export -inkey k.pem -in c.pem -out a.pfx -passout pass:teste')->throw();
    $pfx = file_get_contents($pasta.'/a.pfx');
    array_map('unlink', glob($pasta.'/*'));
    rmdir($pasta);

    expect(Certificado::ler($pfx, 'teste')['titular'])->toBe('CLINICA ANTIGA:12345678000195');
});
