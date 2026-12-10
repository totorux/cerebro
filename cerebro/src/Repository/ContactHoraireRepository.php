<?php

namespace App\Repository;

use App\Entity\ContactHoraire;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ContactHoraire>
 */
class ContactHoraireRepository extends ServiceEntityRepository
{
    /** Nombre de jours d'historique conservés */
    public const CONSERVATION_JOURS = 30;

    private const FUSEAU = 'Europe/Paris';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ContactHoraire::class);
    }

    /**
     * Ajoute un contact à l'heure en cours. Requête unique et atomique (plusieurs postes
     * peuvent appeler en même temps). Une erreur ne doit jamais bloquer la réponse au poste.
     */
    public function compter(?\DateTimeImmutable $quand = null): void
    {
        $quand = ($quand ?? new \DateTimeImmutable('now'))->setTimezone(new \DateTimeZone(self::FUSEAU));
        $connexion = $this->getEntityManager()->getConnection();
        try {
            // 1 ligne touchée = nouvelle heure (insertion), 2 = compteur existant incrémenté
            $lignes = $connexion->executeStatement(
                'INSERT INTO contact_horaire (jour, heure, nb) VALUES (:jour, :heure, 1)
                 ON DUPLICATE KEY UPDATE nb = nb + 1',
                ['jour' => $quand->format('Y-m-d'), 'heure' => (int) $quand->format('G')]
            );
            // Purge de l'historique ancien, une fois par heure seulement
            if ($lignes === 1) {
                $connexion->executeStatement(
                    'DELETE FROM contact_horaire WHERE jour < :limite',
                    ['limite' => $quand->modify('-' . self::CONSERVATION_JOURS . ' days')->format('Y-m-d')]
                );
            }
        } catch (\Throwable) {
            // Statistique seulement : on ignore (table absente avant migration, base occupée…)
        }
    }

    /**
     * Contacts du jour heure par heure : tableau de 24 entiers (index = heure).
     *
     * @return int[]
     */
    public function parHeure(?\DateTimeImmutable $jour = null): array
    {
        $jour = ($jour ?? new \DateTimeImmutable('now'))->setTimezone(new \DateTimeZone(self::FUSEAU));
        $heures = array_fill(0, 24, 0);
        try {
            $lignes = $this->getEntityManager()->getConnection()->fetchAllAssociative(
                'SELECT heure, nb FROM contact_horaire WHERE jour = :jour',
                ['jour' => $jour->format('Y-m-d')]
            );
        } catch (\Throwable) {
            return $heures;
        }
        foreach ($lignes as $ligne) {
            $heures[(int) $ligne['heure']] = (int) $ligne['nb'];
        }

        return $heures;
    }
}
