<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Langues de l'interface : liste des langues proposées et langue par défaut (CEREBRO_LOCALE).
 */
class Langues
{
    /** code => nom affiché (dans sa propre langue) */
    public const DISPONIBLES = ['fr' => 'Français', 'en' => 'English'];

    private readonly string $defaut;

    public function __construct(#[Autowire('%cerebro.locale%')] ?string $defaut = 'fr')
    {
        $this->defaut = $this->normaliser($defaut) ?? 'fr';
    }

    /** Code de langue reconnu (fr, en), ou null. Accepte « EN », « en_GB », « en-US »… */
    public function normaliser(?string $langue): ?string
    {
        $code = strtolower(substr(trim((string) $langue), 0, 2));

        return isset(self::DISPONIBLES[$code]) ? $code : null;
    }

    public function getDefaut(): string
    {
        return $this->defaut;
    }

    /** @return array<string, string> */
    public function getDisponibles(): array
    {
        return self::DISPONIBLES;
    }
}
