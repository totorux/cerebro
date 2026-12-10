<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Changement manuel du mot de passe : mots de passe saisis par l'admin (chiffrés) et date de saisie.
 * EN: manual password change: admin-entered passwords (encrypted) and entry date.
 */
final class Version20261126000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Changement manuel du mot de passe : saisie admin chiffrée';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateurs ADD mdp_changement LONGTEXT DEFAULT NULL, ADD mdp_changement_date DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateurs DROP mdp_changement, DROP mdp_changement_date');
    }
}
