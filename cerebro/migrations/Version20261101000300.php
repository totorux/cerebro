<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Comptes de connexion (locaux ou AD) et groupes internes portant les droits par outil.
 *
 * Groupe « Administrateurs » : tous les droits en modification, et groupe par défaut des
 * comptes AD créés à leur première connexion. Les administrateurs AD actuels (membres du
 * groupe de l'annuaire autorisé par EXTERNAL_AUTH_LDAP_QUERY_STRING) gardent donc tous
 * leurs droits au déploiement. Décocher « groupe par défaut » une fois les droits répartis.
 */
final class Version20261101000300 extends AbstractMigration
{
    /** Outils connus à la date de la migration (App\Security\Outils::CATALOGUE) */
    private const OUTILS = [
        'tokens', 'imprimantes', 'partages', 'vpn', 'certificats', 'bureau', 'applications', 'tse',
        'debs', 'referentiels', 'journal', 'statut', 'import', 'acces',
    ];

    public function getDescription(): string
    {
        return 'Comptes Cerebro (locaux / AD), groupes internes et droits par outil';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE cerebro_compte (id INT AUTO_INCREMENT NOT NULL, identifiant VARCHAR(180) NOT NULL, source VARCHAR(10) NOT NULL, nom VARCHAR(255) DEFAULT NULL, mot_de_passe VARCHAR(255) DEFAULT NULL, super_admin TINYINT DEFAULT 0 NOT NULL, actif TINYINT DEFAULT 1 NOT NULL, cree_le DATETIME NOT NULL, derniere_connexion DATETIME DEFAULT NULL, UNIQUE INDEX UNIQ_720C78FDC90409EC (identifiant), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE cerebro_groupe (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(100) NOT NULL, description VARCHAR(255) DEFAULT NULL, droits JSON NOT NULL, defaut_ad TINYINT DEFAULT 0 NOT NULL, UNIQUE INDEX UNIQ_B943A6BC6C6E55B5 (nom), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE cerebro_compte_groupe (compte_id INT NOT NULL, groupe_acces_id INT NOT NULL, INDEX IDX_1B943A01F2C56620 (compte_id), INDEX IDX_1B943A016DA7B4DD (groupe_acces_id), PRIMARY KEY (compte_id, groupe_acces_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE cerebro_compte_groupe ADD CONSTRAINT FK_1B943A01F2C56620 FOREIGN KEY (compte_id) REFERENCES cerebro_compte (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE cerebro_compte_groupe ADD CONSTRAINT FK_1B943A016DA7B4DD FOREIGN KEY (groupe_acces_id) REFERENCES cerebro_groupe (id) ON DELETE CASCADE');

        $droits = json_encode(array_fill_keys(self::OUTILS, 'modification'), JSON_THROW_ON_ERROR);
        $this->addSql(
            'INSERT INTO cerebro_groupe (nom, description, droits, defaut_ad) VALUES (?, ?, ?, 1)',
            ['Administrateurs', 'Tous les droits. Groupe par défaut des nouveaux comptes AD (reprise de l\'ancienne version).', $droits]
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE cerebro_compte_groupe DROP FOREIGN KEY FK_1B943A01F2C56620');
        $this->addSql('ALTER TABLE cerebro_compte_groupe DROP FOREIGN KEY FK_1B943A016DA7B4DD');
        $this->addSql('DROP TABLE cerebro_compte_groupe');
        $this->addSql('DROP TABLE cerebro_groupe');
        $this->addSql('DROP TABLE cerebro_compte');
    }
}
