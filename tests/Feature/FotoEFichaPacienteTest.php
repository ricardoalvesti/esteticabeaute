<?php

use App\Domain\Pacientes\FotoPaciente;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Portal\Models\PortalAcesso;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../Support.php';

function jpegDeTeste(int $w = 300, int $h = 200): UploadedFile
{
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, imagecolorallocate($img, 190, 120, 100));
    $arq = tempnam(sys_get_temp_dir(), 'foto').'.jpg';
    imagejpeg($img, $arq);

    return new UploadedFile($arq, 'foto.jpg', 'image/jpeg', null, true);
}

beforeEach(fn () => Storage::fake('docs'));

it('recorta a foto em quadrado, reduz e guarda no disco privado', function () {
    $conta = criarConta();
    $p = comoConta($conta, fn () => Paciente::create(['nome' => 'Ana Souza']));

    comoConta($conta, fn () => FotoPaciente::salvar($p, jpegDeTeste(900, 600)));
    $p->refresh();

    expect($p->foto_path)->toStartWith('fotos/'.$conta->id.'/')->and($p->foto_autorizada_em)->not->toBeNull();
    Storage::disk('docs')->assertExists($p->foto_path);
    [$w, $h] = getimagesizefromstring(Storage::disk('docs')->get($p->foto_path));
    expect([$w, $h])->toBe([FotoPaciente::LADO, FotoPaciente::LADO]);
});

it('troca a foto apagando a anterior e remove quando pedido', function () {
    $conta = criarConta();
    $p = comoConta($conta, fn () => Paciente::create(['nome' => 'Ana Souza']));

    comoConta($conta, fn () => FotoPaciente::salvar($p, jpegDeTeste()));
    $primeira = $p->refresh()->foto_path;
    comoConta($conta, fn () => FotoPaciente::salvar($p, jpegDeTeste()));
    $segunda = $p->refresh()->foto_path;

    expect($segunda)->not->toBe($primeira);
    Storage::disk('docs')->assertMissing($primeira);

    comoConta($conta, fn () => FotoPaciente::remover($p));
    Storage::disk('docs')->assertMissing($segunda);
    expect($p->refresh()->foto_path)->toBeNull();
});

it('recusa arquivo que não é imagem', function () {
    expect(fn () => FotoPaciente::prepararJpeg('isto não é uma imagem'))->toThrow(InvalidArgumentException::class);
});

it('mostra o círculo com as iniciais quando não há foto', function () {
    $conta = criarConta();
    $p = comoConta($conta, fn () => Paciente::create(['nome' => 'Maria da Silva']));

    expect($p->avatarUrl())->toStartWith('data:image/svg+xml;base64,')
        ->and(base64_decode(substr($p->avatarUrl(), strlen('data:image/svg+xml;base64,'))))->toContain('>MS<');
});

it('equipe envia a foto pela rota, só com a autorização marcada', function () {
    $conta = criarConta();
    $p = comoConta($conta, fn () => Paciente::create(['nome' => 'Ana Souza']));

    $this->actingAs(criarUsuario($conta))
        ->post(route('pacientes.foto.salvar', $p->id), ['foto' => jpegDeTeste()])
        ->assertSessionHasErrors('autorizada');

    expect($p->refresh()->foto_path)->toBeNull();
});

it('equipe envia e abre a foto da própria clínica', function () {
    $conta = criarConta();
    $p = comoConta($conta, fn () => Paciente::create(['nome' => 'Ana Souza']));
    $user = criarUsuario($conta);

    $this->actingAs($user)
        ->postJson(route('pacientes.foto.salvar', $p->id), ['foto' => jpegDeTeste(), 'autorizada' => '1'])
        ->assertOk()->assertJson(['tem' => true]);

    expect($p->refresh()->foto_path)->not->toBeNull();
});

it('abre a foto como imagem protegida', function () {
    $conta = criarConta();
    $p = comoConta($conta, fn () => Paciente::create(['nome' => 'Ana Souza']));
    comoConta($conta, fn () => FotoPaciente::salvar($p, jpegDeTeste()));

    $this->actingAs(criarUsuario($conta))->get(route('pacientes.foto', $p->id))
        ->assertOk()->assertHeader('Content-Type', 'image/jpeg');
});

it('não deixa abrir a foto de paciente de outra clínica', function () {
    $a = criarConta();
    $b = criarConta('Outra');
    $p = comoConta($a, fn () => Paciente::create(['nome' => 'Ana Souza']));
    comoConta($a, fn () => FotoPaciente::salvar($p, jpegDeTeste()));

    $this->actingAs(criarUsuario($b))->get(route('pacientes.foto', $p->id))->assertNotFound();
});

it('não deixa trocar a foto de paciente de outra clínica', function () {
    $a = criarConta();
    $b = criarConta('Outra');
    $p = comoConta($a, fn () => Paciente::create(['nome' => 'Ana Souza']));

    $this->actingAs(criarUsuario($b))
        ->postJson(route('pacientes.foto.salvar', $p->id), ['foto' => jpegDeTeste(), 'autorizada' => '1'])
        ->assertNotFound();

    expect($p->refresh()->foto_path)->toBeNull();
});

it('mostra a foto do próprio paciente no portal', function () {
    $conta = criarConta();
    $p = comoConta($conta, fn () => Paciente::create(['nome' => 'Ana Souza', 'aceite_lgpd_em' => now()]));
    comoConta($conta, fn () => FotoPaciente::salvar($p, jpegDeTeste()));
    ['token' => $token] = comoConta($conta, fn () => PortalAcesso::emitir($p, 7, null));

    $this->get('/p/'.$token)->assertRedirect(route('portal.inicio'));
    $this->get(route('portal.inicio'))->assertOk()->assertSee('portal/foto', false);
    $this->get(route('portal.foto'))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
});

it('abre a ficha do paciente com as abas', function () {
    $conta = criarConta();
    $p = comoConta($conta, fn () => Paciente::create(['nome' => 'Ana Souza', 'alergias' => 'dipirona']));

    $this->actingAs(criarUsuario($conta))->get('/pacientes/'.$p->id)
        ->assertOk()
        ->assertSee('Ana Souza')->assertSee('dipirona')
        ->assertSee('Dados')->assertSee('Procedimentos')->assertSee('Exames')->assertSee('Protocolos')->assertSee('Mapas')->assertSee('Suplementação');
});

it('manda a câmera tocar, para a prévia aparecer no iPhone e no iPad', function () {
    $user = criarUsuario($conta = criarConta('Câmera'));
    $p = comoConta($conta, fn () => App\Domain\Pacientes\Models\Paciente::create(['nome' => 'Ana Câmera']));

    $this->actingAs($user)->get("/pacientes/{$p->id}/editar")->assertOk()
        ->assertSee('playsinline', false)->assertSee('.play()', false)->assertSee('Toque para ver a câmera');
});
