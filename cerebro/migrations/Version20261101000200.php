<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Compteur des contacts des postes par heure (graphique de la page d'accueil).
 */
final class Version20261101000200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Table contact_horaire : contacts des postes par jour et par heure';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE contact_horaire (jour DATE NOT NULL, heure SMALLINT NOT NULL, nb INT DEFAULT 0 NOT NULL, PRIMARY KEY (jour, heure)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE contact_horaire');
    }
}
