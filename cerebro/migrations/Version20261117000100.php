<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Groupe « EnAttente » (services) et bureau « EnAttente » (office_place) créés dès l'installation : les postes et
 * utilisateurs importés y sont rangés en attendant leur affectation (leurs ressources ne sont jamais héritées).
 * Jusqu'ici, ils n'étaient créés qu'à l'ouverture de la page Services ou lors d'un import.
 * EN: "EnAttente" group (services) and office (office_place) created at install time: imported computers and users
 *     wait there for their assignment (their resources are never inherited). They used to be created only when the
 *     Services page was opened or during an import.
 */
final class Version20261117000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Groupe et bureau EnAttente créés à l\'installation';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("INSERT INTO services (nom) SELECT 'EnAttente' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM services WHERE nom = 'EnAttente')");
        $this->addSql("INSERT INTO office_place (name) SELECT 'ENATTENTE' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM office_place WHERE UPPER(name) = 'ENATTENTE')");
    }

    public function down(Schema $schema): void
    {
        // Rien : ces enregistrements peuvent déjà porter des postes et des utilisateurs
        // EN: nothing: these records may already hold computers and users
    }
}
