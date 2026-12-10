<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * DBAL 4 n'utilise plus les commentaires « (DC2Type:...) » sur les colonnes : on les retire
 * (sans effet sur les données ; sans effet non plus sur une installation neuve).
 */
final class Version20261101000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Retrait des commentaires DC2Type (Doctrine DBAL 4)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE wg_partage CHANGE date_creation date_creation DATETIME NOT NULL, CHANGE date_utilisation date_utilisation DATETIME DEFAULT NULL, CHANGE date_revocation date_revocation DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE wg_partage CHANGE date_creation date_creation DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', CHANGE date_utilisation date_utilisation DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', CHANGE date_revocation date_revocation DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\'');
    }
}
