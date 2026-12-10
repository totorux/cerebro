<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Nouvelle page « Paquet cerebro-cli » (Deb Repository) : accordée aux groupes qui ont déjà la gestion des dépôts,
 * avec le même niveau de droit.
 * EN: new "cerebro-cli package" page: granted to the groups that already have the repositories management, same level.
 */
final class Version20261106000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Droit de la page Paquet cerebro-cli';
    }

    public function up(Schema $schema): void
    {
        foreach ($this->connection->fetchAllAssociative('SELECT id, droits FROM cerebro_groupe') as $groupe) {
            $droits = json_decode((string) $groupe['droits'], true) ?: [];
            if (isset($droits['debs.depots']) && !isset($droits['debs.client'])) {
                $droits['debs.client'] = $droits['debs.depots'];
                $this->addSql('UPDATE cerebro_groupe SET droits = ? WHERE id = ?', [json_encode($droits, JSON_THROW_ON_ERROR), $groupe['id']]);
            }
        }
    }

    public function down(Schema $schema): void
    {
        foreach ($this->connection->fetchAllAssociative('SELECT id, droits FROM cerebro_groupe') as $groupe) {
            $droits = json_decode((string) $groupe['droits'], true) ?: [];
            if (isset($droits['debs.client'])) {
                unset($droits['debs.client']);
                $this->addSql('UPDATE cerebro_groupe SET droits = ? WHERE id = ?', [json_encode($droits, JSON_THROW_ON_ERROR), $groupe['id']]);
            }
        }
    }
}
