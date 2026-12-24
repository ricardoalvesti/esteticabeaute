<?php

namespace App\Http\Controllers;

use App\Domain\Plataforma\ContatoDoSite;
use Illuminate\Http\Response;

/** Página inicial pública do Harmonisys e os arquivos que os buscadores leem. Não abre sessão nem grava cookie. */
class SiteController extends Controller
{
    /** Perguntas da página; também vão para os dados estruturados, que precisam repetir o texto visível. */
    private const DUVIDAS = [
        'Preciso instalar alguma coisa?' => 'Não. O Harmonisys abre no navegador do celular, do tablet ou do computador. Se quiser, adicione à tela inicial e use como um aplicativo.',
        'Serve para uma clínica pequena?' => 'Sim. Você pode usar só a agenda e as fichas e ligar o resto, como o controle de estoque, quando fizer sentido.',
        'O WhatsApp é enviado sozinho?' => 'O sistema deixa a mensagem pronta e abre a conversa. Quem confere e envia é a sua equipe.',
        'O paciente precisa criar uma senha?' => 'Não. Ele acessa o portal por um link pessoal, com prazo de validade, enviado pela clínica.',
    ];

    public function inicio(): Response
    {
        $titulo = 'Harmonisys: sistema para clínicas de estética e saúde';
        $descricao = 'Agenda, fichas de anamnese, mapa de aplicação, retornos e financeiro para clínicas de estética e saúde. Use no celular, no tablet ou no computador.';

        return response()->view('site.inicio', [
            'titulo' => $titulo,
            'descricao' => $descricao,
            'endereco' => self::endereco('/'),
            'imagem' => self::endereco('/img/site/compartilhar.jpg'),
            'duvidas' => self::DUVIDAS,
            'contato' => ContatoDoSite::atual()->link(),
            'dadosEstruturados' => self::dadosEstruturados($titulo, $descricao),
        ]);
    }

    public function robots(): Response
    {
        // As telas do sistema não são bloqueadas aqui: elas respondem "noindex", e o buscador precisa lê-las para saber.
        return response("User-agent: *\nDisallow:\n\nSitemap: ".self::endereco('/sitemap.xml')."\n")
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    public function sitemap(): Response
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>'.e(self::endereco('/')).'</loc></url></urlset>'."\n";

        return response($xml)->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    /** Sempre o endereço oficial (APP_URL), nunca o que o visitante mandou no pedido. */
    private static function endereco(string $caminho): string
    {
        return rtrim((string) config('app.url'), '/').$caminho;
    }

    private static function dadosEstruturados(string $titulo, string $descricao): array
    {
        $site = self::endereco('/');

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                ['@type' => 'Organization', '@id' => $site.'#organizacao', 'name' => 'Harmonisys', 'url' => $site, 'logo' => self::endereco('/img/icone-180.png')],
                ['@type' => 'WebSite', '@id' => $site.'#site', 'name' => 'Harmonisys', 'alternateName' => 'Harmonisys: Estética & Saúde', 'url' => $site, 'inLanguage' => 'pt-BR', 'publisher' => ['@id' => $site.'#organizacao']],
                ['@type' => 'SoftwareApplication', 'name' => 'Harmonisys', 'headline' => $titulo, 'description' => $descricao, 'url' => $site, 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web', 'inLanguage' => 'pt-BR', 'publisher' => ['@id' => $site.'#organizacao']],
                ['@type' => 'FAQPage', 'mainEntity' => collect(self::DUVIDAS)->map(fn (string $resposta, string $pergunta) => [
                    '@type' => 'Question', 'name' => $pergunta, 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $resposta],
                ])->values()->all()],
            ],
        ];
    }
}
