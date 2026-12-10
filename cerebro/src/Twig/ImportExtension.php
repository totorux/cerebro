<?php

namespace App\Twig;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Attribute\AsTwigFunction;

/**
 * import_disponible() : une source externe est définie (annuaire LDAP ou base externe), l'import a un sens.
 * Sinon le bouton « Import AD » et l'étape « Importer » de l'accueil sont masqués.
 * EN: import_disponible(): an external source is defined (LDAP directory or external database), the import makes
 *     sense. Otherwise the "Import AD" button and the dashboard "Import" step are hidden.
 */
class ImportExtension
{
    public function __construct(
        #[Autowire('%external_ldap_server%')] private readonly ?string $ldap,
        #[Autowire('%external_db_host%')] private readonly ?string $baseExterne,
    ) {
    }

    #[AsTwigFunction(name: 'import_disponible')]
    public function disponible(): bool
    {
        return trim((string) $this->ldap) !== '' || trim((string) $this->baseExterne) !== '';
    }
}
