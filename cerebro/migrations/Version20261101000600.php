<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Signalements des postes pour cerebro-keyring (taux d'adoption des rotations de clés et certificats).
 */
final class Version20261101000600 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'cerebro-keyring : signalements des postes';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE cerebro_keyring_rapport (
            id INT AUTO_INCREMENT NOT NULL,
            nom VARCHAR(255) NOT NULL,
            version VARCHAR(32) DEFAULT NULL,
            cli_version VARCHAR(32) DEFAULT NULL,
            gpg LONGTEXT DEFAULT NULL,
            https_vu VARCHAR(64) DEFAULT NULL,
            confiance VARCHAR(16) DEFAULT NULL,
            sources VARCHAR(16) DEFAULT NULL,
            ip VARCHAR(64) DEFAULT NULL,
            date DATETIME NOT NULL,
            UNIQUE INDEX uniq_keyring_rapport_nom (nom),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');

        // Nouvelle page « Clés et certificats du serveur » : accordée aux seuls groupes qui gèrent les
        // comptes et les groupes de Cerebro (ils pourraient se l'accorder eux-mêmes)
        // EN: new page granted only to the groups managing Cerebro accounts and groups
        foreach ($this->connection->fetchAllAssociative('SELECT id, droits FROM cerebro_groupe') as $groupe) {
            $droits = json_decode((string) $groupe['droits'], true) ?: [];
            if (($droits['acces.groupes'] ?? null) === 'modification' && !isset($droits['certificats.serveur'])) {
                $droits['certificats.serveur'] = 'modification';
                $this->addSql('UPDATE cerebro_groupe SET droits = ? WHERE id = ?', [json_encode($droits, JSON_THROW_ON_ERROR), $groupe['id']]);
            }
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE cerebro_keyring_rapport');
        foreach ($this->connection->fetchAllAssociative('SELECT id, droits FROM cerebro_groupe') as $groupe) {
            $droits = json_decode((string) $groupe['droits'], true) ?: [];
            if (isset($droits['certificats.serveur'])) {
                unset($droits['certificats.serveur']);
                $this->addSql('UPDATE cerebro_groupe SET droits = ? WHERE id = ?', [json_encode($droits, JSON_THROW_ON_ERROR), $groupe['id']]);
            }
        }
    }
}
