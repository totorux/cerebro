<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Langue de l'interface choisie par chaque compte (null : langue par défaut, CEREBRO_LOCALE).
 */
final class Version20261101000500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Comptes Cerebro : langue de l\'interface';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE cerebro_compte ADD langue VARCHAR(5) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE cerebro_compte DROP langue');
    }
}
