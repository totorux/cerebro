<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Suppression du « nombre de bacs » des modèles d'imprimante : remplacé par le nombre de configurations (pilotes),
 * calculé. Le retour arrière recrée la colonne avec ce nombre.
 * EN: removes the printer models' "number of trays": replaced by the computed number of configurations (drivers).
 *     Rolling back recreates the column filled with that number.
 */
final class Version20261209000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Modèles d\'imprimante : nombre de bacs remplacé par le nombre de configurations calculé';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE imprimantes_modeles DROP numbac');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE imprimantes_modeles ADD numbac INT NOT NULL DEFAULT 0');
        $this->addSql('UPDATE imprimantes_modeles m SET numbac = (SELECT COUNT(*) FROM imprimantes_pilotes p WHERE p.modeles_id = m.id)');
        $this->addSql('ALTER TABLE imprimantes_modeles ALTER numbac DROP DEFAULT');
    }
}
