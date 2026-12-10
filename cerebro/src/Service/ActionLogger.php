<?php
// src/Service/ActionLogger.php
namespace App\Service;

use Symfony\Bundle\SecurityBundle\Security;
use App\Entity\Log;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Journal d'utilisation. L'action, le module et le détail sont enregistrés en français (langue de
 * référence, qui sert de clé au catalogue) ; ils sont traduits à l'affichage, dans la langue de
 * celui qui consulte le journal (filtre Twig « journal_trans », JournalExtension).
 *
 *   $logger->log('Création du compte %identifiant%', 'Comptes Cerebro', null, ['%identifiant%' => 'jdupont']);
 */
class ActionLogger
{
    private $em;
    private $security;

    public function __construct(EntityManagerInterface $em, Security $security, private readonly ?TranslatorInterface $translator = null)
    {
        $this->em = $em;
        $this->security = $security;
    }

    /** @param array<string, scalar|null> $parametres remplacements (%nom%) dans l'action et le détail */
    public function log(string $Action, ?string $Module = null, ?string $Details = null, array $parametres = []): void
    {
        $user = $this->security->getUser();
        $username = $user ? $user->getUserIdentifier() : 'Anonyme';

        // Colonnes de 255 caractères : on tronque plutôt que de faire échouer l'action journalisée
        $couper = static fn (?string $t) => $t === null ? null : (mb_strlen($t) > 255 ? mb_substr($t, 0, 254) . '…' : $t);
        // Colonnes Module et Details obligatoires en base : chaîne vide si non fournies
        $log = new Log(
            $couper($username),
            $couper(strtr($Action, $this->chaines($parametres))),
            $couper($Module ?? ''),
            $couper(strtr($Details ?? '', $this->chaines($parametres))),
        );
        $this->em->persist($log);
        $this->em->flush();
    }

    /**
     * Journal avec un détail au format sprintf (ex. « User : %s : %s ») : le format sert de clé
     * au catalogue pour la traduction à l'affichage.
     *
     *   $logger->logf('Ajout', 'Gestion des services', 'Service : %s', $nom);
     */
    public function logf(string $Action, ?string $Module, string $format, mixed ...$valeurs): void
    {
        $valeurs = array_map(static fn ($v) => $v instanceof \Stringable || is_scalar($v) || $v === null ? (string) $v : get_debug_type($v), $valeurs);
        $this->log($Action, $Module, vsprintf($format, $valeurs));
    }

    /** @return array<string, string> */
    private function chaines(array $parametres): array
    {
        return array_map(static fn ($v) => (string) $v, $parametres);
    }
}
