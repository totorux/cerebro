<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Clé publique de chaque poste (chiffrement des mots de passe transmis) et clé en attente (premier arrivé).
 * EN: public key of each computer (encryption of the passwords sent) and pending key (first come).
 */
final class Version20261126000200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Clé publique des postes pour chiffrer les mots de passe transmis';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ordinateur ADD cle_mdp LONGTEXT DEFAULT NULL, ADD cle_mdp_empreinte VARCHAR(64) DEFAULT NULL, ADD cle_mdp_date DATETIME DEFAULT NULL, ADD cle_mdp_attente LONGTEXT DEFAULT NULL, ADD cle_mdp_attente_date DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ordinateur DROP cle_mdp, DROP cle_mdp_empreinte, DROP cle_mdp_date, DROP cle_mdp_attente, DROP cle_mdp_attente_date');
    }
}
