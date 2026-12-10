<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Liste des paquets à supprimer des postes, par distribution (admin/os/, appliquée par cerebro-cli).
 * EN: list of packages to remove from the computers, per distribution (admin/os/, applied by cerebro-cli).
 */
final class Version20261120000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Paquets à supprimer des postes, par distribution';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE os ADD paquets_supprimer JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE os DROP paquets_supprimer');
    }
}
