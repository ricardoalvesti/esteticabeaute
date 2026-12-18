<?php

namespace App\Filament\Clinica\Pages;

use App\Domain\Ajuda\NotasDaVersao as Notas;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;

/**
 * O que mudou em cada versão, em linguagem simples (resources/ajuda/notas-da-versao.md).
 * Lista de versões (por mês, com busca) ao lado e, à direita, a versão escolhida; abre na mais nova.
 */
class NotasDaVersao extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    // Fica no rodapé do menu (hooks/rodape-menu), junto do número da versão.
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Notas da versão';

    protected static ?string $slug = 'notas-da-versao';

    protected string $view = 'filament.pages.notas-da-versao';

    private const MESES = ['', 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];

    #[Url(as: 'versao')]
    public string $versao = '';

    public string $busca = '';

    /** @return list<array{numero: string, data: string, md: string}> */
    public function getVersoes(): array
    {
        return Notas::padrao()->indice();
    }

    /**
     * Versões que casam com a busca (número ou texto), agrupadas por mês de liberação, da mais nova para a mais antiga.
     *
     * @return array<string, list<array{numero: string, data: string, md: string}>>
     */
    public function getGrupos(): array
    {
        $termo = Str::lower(trim($this->busca));
        $grupos = [];

        foreach ($this->getVersoes() as $v) {
            if ($termo !== '' && ! str_contains(Str::lower($v['numero'].' '.$v['md']), $termo)) {
                continue;
            }

            [, $mes, $ano] = explode('/', $v['data']);
            $grupos[self::MESES[(int) $mes].' de '.$ano][] = $v;
        }

        return $grupos;
    }

    /** Versão escolhida; sem escolha (ou número inexistente) abre a mais nova. */
    public function getVersaoAtual(): ?array
    {
        $todas = $this->getVersoes();

        foreach ($todas as $v) {
            if ($v['numero'] === $this->versao) {
                return $v + ['html' => Notas::padrao()->html($v['numero'])];
            }
        }

        return isset($todas[0]) ? $todas[0] + ['html' => Notas::padrao()->html($todas[0]['numero'])] : null;
    }

    /** @return array{anterior: ?array, proxima: ?array}  anterior = mais antiga; proxima = mais nova */
    public function getVizinhas(): array
    {
        $todas = $this->getVersoes();
        $atual = $this->getVersaoAtual();
        $i = $atual ? array_search($atual['numero'], array_column($todas, 'numero'), true) : false;

        return [
            'anterior' => $i === false ? null : ($todas[$i + 1] ?? null),
            'proxima' => $i === false ? null : ($todas[$i - 1] ?? null),
        ];
    }

    public function irPara(string $numero): void
    {
        $this->versao = $numero;
    }

    public function ehMaisNova(array $v): bool
    {
        return ($this->getVersoes()[0]['numero'] ?? null) === $v['numero'];
    }

    public function getIntroducao(): string
    {
        return Str::markdown(Notas::padrao()->introducao());
    }
}
