<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Droits par page du menu (au lieu d'un droit par rubrique) : chaque page reçoit le droit
 * qu'avait sa rubrique. Aucun changement d'accès au déploiement.
 */
final class Version20261101000400 extends AbstractMigration
{
    /** ancienne clé (rubrique) => nouvelles clés (pages) */
    private const CONVERSION = [
        'tokens' => ['tokens.attribution', 'tokens.gestion'],
        'imprimantes' => ['imprimantes.attribution', 'imprimantes.gestion', 'imprimantes.modeles'],
        'partages' => ['partages.attribution', 'partages.gestion'],
        'vpn' => ['vpn.gestion'],
        'certificats' => ['certificats.navigateur', 'certificats.ssh'],
        'bureau' => ['bureau.attribution', 'bureau.reglages'],
        'applications' => ['applications.attribution', 'applications.gestion'],
        'tse' => ['tse.attribution', 'tse.gestion'],
        'debs' => ['debs.paquets', 'debs.depots'],
        'referentiels' => ['global.utilisateurs', 'global.services', 'global.ordinateurs', 'global.lieux', 'global.os', 'global.serveurs', 'global.reseaux'],
        'journal' => ['global.journal'],
        'statut' => ['global.statut'],
        'import' => ['import.ad'],
        'acces' => ['acces.comptes', 'acces.groupes'],
    ];

    public function getDescription(): string
    {
        return 'Comptes Cerebro : droits par page du menu (conversion des droits par rubrique)';
    }

    public function up(Schema $schema): void
    {
        foreach ($this->connection->fetchAllAssociative('SELECT id, droits FROM cerebro_groupe') as $groupe) {
            $anciens = json_decode((string) $groupe['droits'], true) ?: [];
            $nouveaux = [];
            foreach ($anciens as $cle => $niveau) {
                foreach (self::CONVERSION[$cle] ?? [$cle] as $page) {
                    $nouveaux[$page] = $niveau;
                }
            }
            $this->addSql('UPDATE cerebro_groupe SET droits = ? WHERE id = ?', [json_encode($nouveaux, JSON_THROW_ON_ERROR), $groupe['id']]);
        }
    }

    public function down(Schema $schema): void
    {
        // Retour au droit par rubrique : le plus élevé parmi ses pages
        foreach ($this->connection->fetchAllAssociative('SELECT id, droits FROM cerebro_groupe') as $groupe) {
            $pages = json_decode((string) $groupe['droits'], true) ?: [];
            $anciens = [];
            foreach (self::CONVERSION as $rubrique => $cles) {
                foreach ($cles as $page) {
                    $niveau = $pages[$page] ?? null;
                    if ($niveau === 'modification' || ($niveau === 'lecture' && !isset($anciens[$rubrique]))) {
                        $anciens[$rubrique] = $niveau;
                    }
                }
            }
            $this->addSql('UPDATE cerebro_groupe SET droits = ? WHERE id = ?', [json_encode($anciens, JSON_THROW_ON_ERROR), $groupe['id']]);
        }
    }
}
