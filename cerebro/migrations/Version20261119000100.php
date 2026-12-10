<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Dépôt signalé par chaque poste (cerebro-cli, /visu/depot/report) : dépôt réellement utilisé, site détecté,
 * mode du paquet et date du signalement. Le type (stable, testing...) reste dans repo_type.
 * EN: repository reported by each computer: repository actually used, detected site, package mode, report date.
 */
final class Version20261119000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Dépôt signalé par les postes (dépôt, site, mode, date)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ordinateur ADD repo_depot VARCHAR(255) DEFAULT NULL, ADD repo_site VARCHAR(100) DEFAULT NULL, ADD repo_mode VARCHAR(20) DEFAULT NULL, ADD repo_date DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ordinateur DROP repo_depot, DROP repo_site, DROP repo_mode, DROP repo_date');
    }
}
