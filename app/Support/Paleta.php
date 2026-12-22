<?php

namespace App\Support;

use Filament\Support\Colors\Color;

/**
 * Cores dos painéis: Rosé gold (grafite com cobre rosado). Os mesmos tons ficam em resources/css/filament/theme.css;
 * o uso de cada um está em docs/DESIGN-SYSTEM.md. No tema escuro, o CSS troca o grafite pelo cobre claro.
 */
class Paleta
{
    /** Grafite: ações principais. Os tons claros são os rosados, usados em fundos suaves. */
    private const GRAFITE = [
        50 => '#f8f1ee', 100 => '#f3e6e0', 200 => '#eedcd4', 300 => '#dfb5a3', 400 => '#ecb7a2', 500 => '#4a4346',
        600 => '#322d30', 700 => '#242123', 800 => '#1c191b', 900 => '#161415', 950 => '#0f0d0e',
    ];

    /** Cobre: destaque. O texto sobre ele é sempre escuro; como texto, use do 700 em diante. */
    private const COBRE = [
        50 => '#fbf3ef', 100 => '#f7e6df', 200 => '#efd3c7', 300 => '#ecb7a2', 400 => '#e6ae98', 500 => '#e3ab95',
        600 => '#dca18a', 700 => '#8c4a33', 800 => '#6f3a28', 900 => '#562d1f', 950 => '#2b130b',
    ];

    /** Pérola: neutros quentes para textos, bordas e fundos. */
    private const PEROLA = [
        50 => '#f8f5f4', 100 => '#f3f0ef', 200 => '#ddd5d2', 300 => '#c9bfbb', 400 => '#786d6d', 500 => '#625a5a',
        600 => '#554e4e', 700 => '#423c3e', 800 => '#2f2b2d', 900 => '#1b191a', 950 => '#131111',
    ];

    /** @return array<string, array<int, string>> */
    public static function filament(): array
    {
        return [
            'primary' => self::tons(self::GRAFITE),
            'accent' => self::tons(self::COBRE),
            'gray' => self::tons(self::PEROLA),
            'danger' => Color::Red,
            'warning' => Color::Amber,
            'success' => Color::Emerald,
            'info' => Color::Sky,
        ];
    }

    /**
     * @param  array<int, string>  $hex
     * @return array<int, string>
     */
    private static function tons(array $hex): array
    {
        return array_map(fn (string $cor): string => Color::convertToOklch($cor), $hex);
    }
}
