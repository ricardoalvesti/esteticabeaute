<?php

namespace App\Console\Commands;

use App\Domain\Plataforma\ContatoDoSite;
use App\Support\Rls;
use App\Support\Turnstile;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * Lista de conferência técnica antes de abrir para clientes. Sai com erro se algo CRÍTICO falhar.
 * Rode no servidor de produção: `php artisan es:producao:verificar`.
 */
class VerificarProducao extends Command
{
    protected $signature = 'es:producao:verificar';

    protected $description = 'Confere configuração, segurança, banco (RLS), e-mail e backup para produção';

    private int $criticos = 0;

    private int $avisos = 0;

    public function handle(): int
    {
        $this->line('Conferência de produção — Harmonisys');
        $this->newLine();

        $this->secao('Aplicação');
        $this->checa(app()->environment('production'), 'APP_ENV=production', 'Está em "'.app()->environment().'".', critico: true);
        $this->checa(config('app.debug') === false, 'APP_DEBUG=false', 'Debug ligado expõe detalhes internos a quem errar uma URL.', critico: true);
        $this->checa(filled(config('app.key')), 'APP_KEY definida', 'Gere com php artisan key:generate.', critico: true);
        $this->checa(str_starts_with((string) config('app.url'), 'https://'), 'APP_URL usa https://', 'Use o endereço público com HTTPS.', critico: true);
        $this->checa((bool) config('session.secure'), 'SESSION_SECURE_COOKIE=true', 'Sem isso o cookie de sessão pode trafegar sem HTTPS.', critico: true);

        $this->checa(Turnstile::ligado(), 'Verificação da Cloudflare ligada nas telas de acesso', 'Preencha TURNSTILE_SITE_KEY e TURNSTILE_SECRET_KEY no .env (docs/DEPLOY-HGTECH.md).');

        $this->secao('Banco de dados');
        try {
            $ignora = Rls::conexaoIgnoraRls();
            $this->checa(! $ignora, 'A aplicação conecta com papel que obedece ao RLS', 'O papel atual é superusuário/BYPASSRLS: o isolamento do banco NÃO protege. Use DB_USERNAME=es_app (php artisan es:banco:preparar).', critico: true);
            $descobertas = Rls::tabelasDescobertas();
            $this->checa($descobertas === [], 'Todas as tabelas de clínica têm RLS', 'Sem RLS: '.implode(', ', $descobertas), critico: true);
        } catch (Throwable $e) {
            $this->checa(false, 'Banco acessível', $e->getMessage(), critico: true);
        }

        $this->secao('Cofre');
        $this->checa(strlen((string) base64_decode((string) config('cofre.publica'), true)) === SODIUM_CRYPTO_BOX_PUBLICKEYBYTES, 'COFRE_CHAVE_PUBLICA definida', 'Sem ela as clínicas não conseguem guardar o certificado. Gere com es:cofre:gerar-chaves.', critico: true);
        $this->checa(! is_file((string) config('cofre.privada_arquivo')), 'A aplicação web não enxerga a chave privada do cofre', 'Só o worker pode ter a chave privada. Confira os "secrets" do docker compose.', critico: true);

        $privada = (string) env('COFRE_CHAVE_PRIVADA_ARQUIVO', '../es-segredos/cofre_privada');
        $this->checa(! str_starts_with((string) realpath(base_path($privada)), base_path().DIRECTORY_SEPARATOR), 'A chave privada do cofre fica fora da pasta do projeto', 'Mova o arquivo: a aplicação web enxerga tudo o que está no projeto.', critico: true);

        $this->secao('E-mail e serviços');
        $mailer = (string) config('mail.default');
        $this->checa(! in_array($mailer, ['log', 'array'], true), "MAIL_MAILER={$mailer} envia de verdade", 'Com "log" os lembretes por e-mail não saem. Teste: php artisan es:email:testar seu@email.', critico: true);
        $this->checa(! str_ends_with((string) config('mail.from.address'), '.local'), 'Remetente de e-mail com domínio real', 'MAIL_FROM_ADDRESS ainda usa .local.');
        $this->checa(filled(config('database.redis.default.password')), 'Redis com senha', 'Redis sem senha: não exponha a porta fora da rede interna.');

        try {
            $gotenberg = rtrim((string) env('GOTENBERG_URL', 'http://gotenberg:3000'), '/');
            $this->checa(Http::timeout(5)->get($gotenberg.'/health')->successful(), 'Gotenberg (PDF) responde', 'PDFs não serão gerados.');
        } catch (Throwable) {
            $this->checa(false, 'Gotenberg (PDF) responde', 'Sem resposta: PDFs não serão gerados.');
        }

        $this->secao('Página inicial');
        try {
            $this->checa(ContatoDoSite::atual()->link() !== null, 'WhatsApp do "Fale conosco" definido', 'Sem ele o botão não aparece. Preencha em /plataforma/pagina-inicial.');
        } catch (Throwable $e) {
            $this->checa(false, 'WhatsApp do "Fale conosco" definido', $e->getMessage());
        }

        $this->secao('Arquivos e backup');
        $this->checa(is_writable(storage_path('app/docs')) || is_writable(storage_path('app')), 'Pasta de documentos gravável', 'Exames enviados não seriam salvos.', critico: true);

        $ultimo = storage_path('app/backups/ULTIMO_OK');
        if (is_file($ultimo)) {
            $horas = (int) now()->diffInHours(Carbon::parse(trim((string) file_get_contents($ultimo))), true);
            $this->checa($horas <= 36, "Último backup há {$horas}h", 'Backup antigo: confira o serviço "backup" (docker compose logs backup).', critico: true);
        } else {
            $this->checa(false, 'Backup automático encontrado', 'Nenhum backup registrado. Suba o serviço "backup" e confira docs/PRODUCAO.md.', critico: true);
        }

        $this->secao('Vulnerabilidades conhecidas (CVE)');
        $this->auditaComposer();

        $this->newLine();

        if ($this->criticos > 0) {
            $this->error("{$this->criticos} problema(s) crítico(s) e {$this->avisos} aviso(s). Não abra para clientes ainda.");

            return self::FAILURE;
        }

        $this->info("Sem problemas críticos. {$this->avisos} aviso(s).");

        return self::SUCCESS;
    }

    /** Consulta os avisos de segurança dos pacotes PHP instalados (composer.lock). Precisa de internet. */
    private function auditaComposer(): void
    {
        try {
            $r = Process::path(base_path())->timeout(60)->run(['composer', 'audit', '--locked', '--format=json', '--no-interaction']);
            $dados = json_decode($r->output(), true);

            if (! is_array($dados) || ! isset($dados['advisories'])) {
                $this->checa(false, 'Auditoria de pacotes PHP (composer audit)', 'Não consegui consultar os avisos (sem internet ou composer ausente). Rode "composer audit" manualmente.');

                return;
            }

            $pacotes = array_keys($dados['advisories']);
            $this->checa($pacotes === [], 'Pacotes PHP sem vulnerabilidade conhecida', 'Atualize: '.implode(', ', $pacotes).' (composer update <pacote>; depois rode os testes).', critico: true);
        } catch (Throwable $e) {
            $this->checa(false, 'Auditoria de pacotes PHP (composer audit)', 'Falhou: '.$e->getMessage());
        }
    }

    private function secao(string $titulo): void
    {
        $this->newLine();
        $this->line("<options=bold>{$titulo}</>");
    }

    private function checa(bool $ok, string $item, string $dica, bool $critico = false): void
    {
        if ($ok) {
            $this->line("  <info>OK</info>       {$item}");

            return;
        }

        if ($critico) {
            $this->criticos++;
            $this->line("  <fg=red>CRÍTICO</>  {$item}\n            {$dica}");
        } else {
            $this->avisos++;
            $this->line("  <comment>AVISO</comment>    {$item}\n            {$dica}");
        }
    }
}
