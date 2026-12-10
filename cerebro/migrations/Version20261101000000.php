<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Migration de référence de Cerebro 2 (Symfony 7.4) : schéma complet tel qu'il était après la
 * dernière migration de l'ancienne version (Version20261012100000, Symfony 4.4).
 *
 * - Nouvelle installation : crée toutes les tables.
 * - Base existante : NON exécutée. La commande cerebro:migrations:reprise (lancée par l'entrypoint)
 *   la note comme déjà exécutée, après avoir vérifié que l'ancienne base est bien à jour.
 *
 * Générée par doctrine:migrations:dump-schema à partir du schéma de production du 15/10/2026.
 * Les tables archive_* (anciennes entités) n'en font pas partie.
 */
final class Version20261101000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Cerebro 2 : schéma de référence (reprise de la version Symfony 4.4)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform,
            'Cerebro nécessite MariaDB ou MySQL.'
        );

        $this->addSql('CREATE TABLE applications (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, descriptions VARCHAR(255) CHARACTER SET utf8mb4 DEFAULT NULL COLLATE `utf8mb4_unicode_ci`, scripts VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE applications_services (applications_id INT NOT NULL, services_id INT NOT NULL, INDEX IDX_8C923D5629A0022 (applications_id), INDEX IDX_8C923D56AEF5A6C1 (services_id), PRIMARY KEY (applications_id, services_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE certificate (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, fichier VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, datecreation DATE NOT NULL, dateexpiration DATE NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE debs (id INT AUTO_INCREMENT NOT NULL, system_id INT DEFAULT NULL, name VARCHAR(255) CHARACTER SET utf8mb4 DEFAULT NULL COLLATE `utf8mb4_unicode_ci`, version VARCHAR(255) CHARACTER SET utf8mb4 DEFAULT NULL COLLATE `utf8mb4_unicode_ci`, file VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, date DATETIME NOT NULL, repochk TINYINT DEFAULT NULL, INDEX IDX_45DB9F20D0952FA5 (system_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE debsmultirem (id INT AUTO_INCREMENT NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE debsmultirem_debs (debsmultirem_id INT NOT NULL, debs_id INT NOT NULL, INDEX IDX_B7B182A6AA3E836 (debsmultirem_id), INDEX IDX_B7B182AB9D41E1C (debs_id), PRIMARY KEY (debsmultirem_id, debs_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE desktop_conf (id INT AUTO_INCREMENT NOT NULL, os_id INT DEFAULT NULL, name VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, script VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, INDEX IDX_63782A893DCA04D1 (os_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE desktop_conf_services (desktop_conf_id INT NOT NULL, services_id INT NOT NULL, INDEX IDX_AE558F3BAEF5A6C1 (services_id), INDEX IDX_AE558F3BB910D07A (desktop_conf_id), PRIMARY KEY (desktop_conf_id, services_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE fincance_non_ad (id INT AUTO_INCREMENT NOT NULL, utilisateurs VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE gestions_rep (id INT AUTO_INCREMENT NOT NULL, system_id INT DEFAULT NULL, repo VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, status TINYINT NOT NULL, action VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, maj TINYINT NOT NULL, date DATETIME NOT NULL, INDEX IDX_4EFEB6DD0952FA5 (system_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE imprimantes_modeles (id INT AUTO_INCREMENT NOT NULL, os_id INT DEFAULT NULL, ref VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, nom VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, numbac INT NOT NULL, INDEX IDX_8567BB063DCA04D1 (os_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE imprimantes_pilotes (id INT AUTO_INCREMENT NOT NULL, modeles_id INT DEFAULT NULL, ppd VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, nom VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, hash LONGTEXT CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, INDEX IDX_18CFFC78708408C (modeles_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE ipsite (id INT AUTO_INCREMENT NOT NULL, ip_site VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, ini_site VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, repo_status TINYINT NOT NULL, status_id VARCHAR(255) CHARACTER SET utf8mb4 DEFAULT NULL COLLATE `utf8mb4_unicode_ci`, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE log (id INT AUTO_INCREMENT NOT NULL, date DATETIME NOT NULL, user VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, action VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, details VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, module VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE office_place (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, address VARCHAR(255) CHARACTER SET utf8mb4 DEFAULT NULL COLLATE `utf8mb4_unicode_ci`, UNIQUE INDEX UNIQ_7D46F04D5E237E06 (name), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE ordinateur (id INT AUTO_INCREMENT NOT NULL, service_id INT DEFAULT NULL, office_id INT DEFAULT NULL, num_s VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, nom VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, loked TINYINT DEFAULT NULL, contact_date DATETIME DEFAULT NULL, ip_adress VARCHAR(255) CHARACTER SET utf8mb4 DEFAULT NULL COLLATE `utf8mb4_unicode_ci`, lastupgrade_date DATETIME DEFAULT NULL, repo_type VARCHAR(255) CHARACTER SET utf8mb4 DEFAULT NULL COLLATE `utf8mb4_unicode_ci`, INDEX IDX_8712E8DBED5CA9E6 (service_id), INDEX IDX_8712E8DBFFA0C224 (office_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE ordinateur_services (ordinateur_id INT NOT NULL, services_id INT NOT NULL, INDEX IDX_6861ECBE828317CA (ordinateur_id), INDEX IDX_6861ECBEAEF5A6C1 (services_id), PRIMARY KEY (ordinateur_id, services_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE ordinateur_utilisateurs (ordinateur_id INT NOT NULL, utilisateurs_id INT NOT NULL, INDEX IDX_E1D3E4561E969C5 (utilisateurs_id), INDEX IDX_E1D3E456828317CA (ordinateur_id), PRIMARY KEY (ordinateur_id, utilisateurs_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE os (id INT AUTO_INCREMENT NOT NULL, system VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE partages (id INT AUTO_INCREMENT NOT NULL, serveur_id INT DEFAULT NULL, id_service_id INT DEFAULT NULL, nom_partage VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, arguments LONGTEXT CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, INDEX IDX_B18F11CA48D62931 (id_service_id), INDEX IDX_B18F11CAB8F06499 (serveur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE printer (id INT AUTO_INCREMENT NOT NULL, office_id INT NOT NULL, model_id INT NOT NULL, inventory_number VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, name VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, ip_address VARCHAR(255) CHARACTER SET utf8mb4 DEFAULT NULL COLLATE `utf8mb4_unicode_ci`, published TINYINT NOT NULL, INDEX IDX_8D4C79ED7975B7E7 (model_id), INDEX IDX_8D4C79EDFFA0C224 (office_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE printer_ordinateur (printer_id INT NOT NULL, ordinateur_id INT NOT NULL, INDEX IDX_F23C384946EC494A (printer_id), INDEX IDX_F23C3849828317CA (ordinateur_id), PRIMARY KEY (printer_id, ordinateur_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE serveurs (id INT AUTO_INCREMENT NOT NULL, nom_serveur VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, adresse VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, option_montage VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE serveurs_tse (id INT AUTO_INCREMENT NOT NULL, nom_serveur VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, ipserveur VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE serveurs_tse_services (serveurs_tse_id INT NOT NULL, services_id INT NOT NULL, INDEX IDX_25D4A9257A9EE1AE (serveurs_tse_id), INDEX IDX_25D4A925AEF5A6C1 (services_id), PRIMARY KEY (serveurs_tse_id, services_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE serveur_statut (id INT AUTO_INCREMENT NOT NULL, statuts INT NOT NULL, openvpn TINYINT DEFAULT NULL, proxy TINYINT DEFAULT NULL, wggsm TINYINT DEFAULT NULL, wgpc TINYINT DEFAULT NULL, menus_masques VARCHAR(255) CHARACTER SET utf8mb4 DEFAULT NULL COLLATE `utf8mb4_unicode_ci`, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE services (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, UNIQUE INDEX UNIQ_7332E1696C6E55B5 (nom), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE sshkey (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, pubkey LONGTEXT CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE token (id INT AUTO_INCREMENT NOT NULL, model VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, num_serie VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, u2f LONGTEXT CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, luks VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, ceated_at DATETIME NOT NULL, expire_at DATETIME NOT NULL, lost TINYINT NOT NULL, lostdate DATE DEFAULT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE utilisateurs (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, login VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, partage_perso TINYINT DEFAULT NULL, nv_mdp TINYINT DEFAULT NULL, ip_ovpn VARCHAR(255) CHARACTER SET utf8mb4 DEFAULT NULL COLLATE `utf8mb4_unicode_ci`, ip_wggsm VARCHAR(255) CHARACTER SET utf8mb4 DEFAULT NULL COLLATE `utf8mb4_unicode_ci`, ip_wgpc VARCHAR(255) CHARACTER SET utf8mb4 DEFAULT NULL COLLATE `utf8mb4_unicode_ci`, chgt_mdp_auto TINYINT DEFAULT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE utilisateurs_applications (id INT AUTO_INCREMENT NOT NULL, utilisateur_id INT NOT NULL, UNIQUE INDEX UNIQ_6EDEBC2EFB88E14F (utilisateur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE utilisateurs_applications_applications (utilisateurs_applications_id INT NOT NULL, applications_id INT NOT NULL, INDEX IDX_7E9A00729A0022 (applications_id), INDEX IDX_7E9A0077D89B0D3 (utilisateurs_applications_id), PRIMARY KEY (utilisateurs_applications_id, applications_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE utilisateurs_desktop (id INT AUTO_INCREMENT NOT NULL, utilisateur_id INT NOT NULL, UNIQUE INDEX UNIQ_7976CF1FB88E14F (utilisateur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE utilisateurs_desktop_desktop_conf (utilisateurs_desktop_id INT NOT NULL, desktop_conf_id INT NOT NULL, INDEX IDX_C18316117564FE9C (utilisateurs_desktop_id), INDEX IDX_C1831611B910D07A (desktop_conf_id), PRIMARY KEY (utilisateurs_desktop_id, desktop_conf_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE utilisateurs_partages (id INT AUTO_INCREMENT NOT NULL, utilisateur_id INT NOT NULL, UNIQUE INDEX UNIQ_AA8042D8FB88E14F (utilisateur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE utilisateurs_partages_partages (utilisateurs_partages_id INT NOT NULL, partages_id INT NOT NULL, INDEX IDX_6BB9AA61CA2C0FB5 (utilisateurs_partages_id), INDEX IDX_6BB9AA61D4A76BB6 (partages_id), PRIMARY KEY (utilisateurs_partages_id, partages_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE utilisateurs_services (utilisateurs_id INT NOT NULL, services_id INT NOT NULL, INDEX IDX_683DB27B1E969C5 (utilisateurs_id), INDEX IDX_683DB27BAEF5A6C1 (services_id), PRIMARY KEY (utilisateurs_id, services_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE utilisateurs_token (id INT AUTO_INCREMENT NOT NULL, utilisateur_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_BCBF24C4FB88E14F (utilisateur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE utilisateurs_token_token (utilisateurs_token_id INT NOT NULL, token_id INT NOT NULL, INDEX IDX_E262C17941DEE7B9 (token_id), INDEX IDX_E262C1795AD1B4AB (utilisateurs_token_id), PRIMARY KEY (utilisateurs_token_id, token_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE utilisateurs_tse (id INT AUTO_INCREMENT NOT NULL, utilisateurs_id INT NOT NULL, UNIQUE INDEX UNIQ_15A811B91E969C5 (utilisateurs_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE utilisateurs_tse_serveurs_tse (utilisateurs_tse_id INT NOT NULL, serveurs_tse_id INT NOT NULL, INDEX IDX_384157BC271A0870 (utilisateurs_tse_id), INDEX IDX_384157BC7A9EE1AE (serveurs_tse_id), PRIMARY KEY (utilisateurs_tse_id, serveurs_tse_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE vpn (id INT AUTO_INCREMENT NOT NULL, id_utilisateurs_id INT NOT NULL, acces_vpn TINYINT DEFAULT NULL, acces_proxy TINYINT DEFAULT NULL, rev_date DATETIME DEFAULT NULL, commentaires VARCHAR(255) CHARACTER SET utf8mb4 DEFAULT NULL COLLATE `utf8mb4_unicode_ci`, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, wggsm TINYINT DEFAULT NULL, wgpc TINYINT DEFAULT NULL, date_creation_wgpc DATETIME DEFAULT NULL, date_creation_wggsm DATETIME DEFAULT NULL, UNIQUE INDEX UNIQ_2A08F859E8B7AA4D (id_utilisateurs_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE wg_partage (id INT AUTO_INCREMENT NOT NULL, vpn_id INT NOT NULL, type VARCHAR(10) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, token_hash VARCHAR(64) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, date_creation DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', date_utilisation DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', ip_utilisation VARCHAR(45) CHARACTER SET utf8mb4 DEFAULT NULL COLLATE `utf8mb4_unicode_ci`, date_revocation DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', cree_par VARCHAR(180) CHARACTER SET utf8mb4 DEFAULT NULL COLLATE `utf8mb4_unicode_ci`, INDEX IDX_55E5BA80D79233A2 (vpn_id), INDEX idx_wg_partage_vpn_type (vpn_id, type), UNIQUE INDEX UNIQ_55E5BA80B3BC57DA (token_hash), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');

        // Clés étrangères, une fois toutes les tables créées
        $this->addSql('ALTER TABLE applications_services ADD CONSTRAINT `FK_8C923D5629A0022` FOREIGN KEY (applications_id) REFERENCES applications (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE applications_services ADD CONSTRAINT `FK_8C923D56AEF5A6C1` FOREIGN KEY (services_id) REFERENCES services (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE debs ADD CONSTRAINT `FK_45DB9F20D0952FA5` FOREIGN KEY (system_id) REFERENCES os (id)');
        $this->addSql('ALTER TABLE debsmultirem_debs ADD CONSTRAINT `FK_B7B182A6AA3E836` FOREIGN KEY (debsmultirem_id) REFERENCES debsmultirem (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE debsmultirem_debs ADD CONSTRAINT `FK_B7B182AB9D41E1C` FOREIGN KEY (debs_id) REFERENCES debs (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE desktop_conf ADD CONSTRAINT `FK_63782A893DCA04D1` FOREIGN KEY (os_id) REFERENCES os (id)');
        $this->addSql('ALTER TABLE desktop_conf_services ADD CONSTRAINT `FK_AE558F3BAEF5A6C1` FOREIGN KEY (services_id) REFERENCES services (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE desktop_conf_services ADD CONSTRAINT `FK_AE558F3BB910D07A` FOREIGN KEY (desktop_conf_id) REFERENCES desktop_conf (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE gestions_rep ADD CONSTRAINT `FK_4EFEB6DD0952FA5` FOREIGN KEY (system_id) REFERENCES os (id)');
        $this->addSql('ALTER TABLE imprimantes_modeles ADD CONSTRAINT `FK_8567BB063DCA04D1` FOREIGN KEY (os_id) REFERENCES os (id)');
        $this->addSql('ALTER TABLE imprimantes_pilotes ADD CONSTRAINT `FK_18CFFC78708408C` FOREIGN KEY (modeles_id) REFERENCES imprimantes_modeles (id)');
        $this->addSql('ALTER TABLE ordinateur ADD CONSTRAINT `FK_8712E8DBED5CA9E6` FOREIGN KEY (service_id) REFERENCES services (id)');
        $this->addSql('ALTER TABLE ordinateur ADD CONSTRAINT `FK_8712E8DBFFA0C224` FOREIGN KEY (office_id) REFERENCES office_place (id)');
        $this->addSql('ALTER TABLE ordinateur_services ADD CONSTRAINT `FK_6861ECBE828317CA` FOREIGN KEY (ordinateur_id) REFERENCES ordinateur (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ordinateur_services ADD CONSTRAINT `FK_6861ECBEAEF5A6C1` FOREIGN KEY (services_id) REFERENCES services (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ordinateur_utilisateurs ADD CONSTRAINT `FK_E1D3E4561E969C5` FOREIGN KEY (utilisateurs_id) REFERENCES utilisateurs (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ordinateur_utilisateurs ADD CONSTRAINT `FK_E1D3E456828317CA` FOREIGN KEY (ordinateur_id) REFERENCES ordinateur (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE partages ADD CONSTRAINT `FK_B18F11CA48D62931` FOREIGN KEY (id_service_id) REFERENCES services (id)');
        $this->addSql('ALTER TABLE partages ADD CONSTRAINT `FK_B18F11CAB8F06499` FOREIGN KEY (serveur_id) REFERENCES serveurs (id)');
        $this->addSql('ALTER TABLE printer ADD CONSTRAINT `FK_8D4C79ED7975B7E7` FOREIGN KEY (model_id) REFERENCES imprimantes_modeles (id)');
        $this->addSql('ALTER TABLE printer ADD CONSTRAINT `FK_8D4C79EDFFA0C224` FOREIGN KEY (office_id) REFERENCES office_place (id)');
        $this->addSql('ALTER TABLE printer_ordinateur ADD CONSTRAINT `FK_F23C384946EC494A` FOREIGN KEY (printer_id) REFERENCES printer (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE printer_ordinateur ADD CONSTRAINT `FK_F23C3849828317CA` FOREIGN KEY (ordinateur_id) REFERENCES ordinateur (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE serveurs_tse_services ADD CONSTRAINT `FK_25D4A9257A9EE1AE` FOREIGN KEY (serveurs_tse_id) REFERENCES serveurs_tse (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE serveurs_tse_services ADD CONSTRAINT `FK_25D4A925AEF5A6C1` FOREIGN KEY (services_id) REFERENCES services (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE utilisateurs_applications ADD CONSTRAINT `FK_6EDEBC2EFB88E14F` FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs (id)');
        $this->addSql('ALTER TABLE utilisateurs_applications_applications ADD CONSTRAINT `FK_7E9A00729A0022` FOREIGN KEY (applications_id) REFERENCES applications (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE utilisateurs_applications_applications ADD CONSTRAINT `FK_7E9A0077D89B0D3` FOREIGN KEY (utilisateurs_applications_id) REFERENCES utilisateurs_applications (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE utilisateurs_desktop ADD CONSTRAINT `FK_7976CF1FB88E14F` FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs (id)');
        $this->addSql('ALTER TABLE utilisateurs_desktop_desktop_conf ADD CONSTRAINT `FK_C18316117564FE9C` FOREIGN KEY (utilisateurs_desktop_id) REFERENCES utilisateurs_desktop (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE utilisateurs_desktop_desktop_conf ADD CONSTRAINT `FK_C1831611B910D07A` FOREIGN KEY (desktop_conf_id) REFERENCES desktop_conf (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE utilisateurs_partages ADD CONSTRAINT `FK_AA8042D8FB88E14F` FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs (id)');
        $this->addSql('ALTER TABLE utilisateurs_partages_partages ADD CONSTRAINT `FK_6BB9AA61CA2C0FB5` FOREIGN KEY (utilisateurs_partages_id) REFERENCES utilisateurs_partages (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE utilisateurs_partages_partages ADD CONSTRAINT `FK_6BB9AA61D4A76BB6` FOREIGN KEY (partages_id) REFERENCES partages (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE utilisateurs_services ADD CONSTRAINT `FK_683DB27B1E969C5` FOREIGN KEY (utilisateurs_id) REFERENCES utilisateurs (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE utilisateurs_services ADD CONSTRAINT `FK_683DB27BAEF5A6C1` FOREIGN KEY (services_id) REFERENCES services (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE utilisateurs_token ADD CONSTRAINT `FK_BCBF24C4FB88E14F` FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs (id)');
        $this->addSql('ALTER TABLE utilisateurs_token_token ADD CONSTRAINT `FK_E262C17941DEE7B9` FOREIGN KEY (token_id) REFERENCES token (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE utilisateurs_token_token ADD CONSTRAINT `FK_E262C1795AD1B4AB` FOREIGN KEY (utilisateurs_token_id) REFERENCES utilisateurs_token (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE utilisateurs_tse ADD CONSTRAINT `FK_15A811B91E969C5` FOREIGN KEY (utilisateurs_id) REFERENCES utilisateurs (id)');
        $this->addSql('ALTER TABLE utilisateurs_tse_serveurs_tse ADD CONSTRAINT `FK_384157BC271A0870` FOREIGN KEY (utilisateurs_tse_id) REFERENCES utilisateurs_tse (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE utilisateurs_tse_serveurs_tse ADD CONSTRAINT `FK_384157BC7A9EE1AE` FOREIGN KEY (serveurs_tse_id) REFERENCES serveurs_tse (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE vpn ADD CONSTRAINT `FK_2A08F859E8B7AA4D` FOREIGN KEY (id_utilisateurs_id) REFERENCES utilisateurs (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE wg_partage ADD CONSTRAINT `FK_55E5BA80D79233A2` FOREIGN KEY (vpn_id) REFERENCES vpn (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('SET FOREIGN_KEY_CHECKS = 0');
        $this->addSql('DROP TABLE IF EXISTS wg_partage');
        $this->addSql('DROP TABLE IF EXISTS vpn');
        $this->addSql('DROP TABLE IF EXISTS utilisateurs_tse_serveurs_tse');
        $this->addSql('DROP TABLE IF EXISTS utilisateurs_tse');
        $this->addSql('DROP TABLE IF EXISTS utilisateurs_token_token');
        $this->addSql('DROP TABLE IF EXISTS utilisateurs_token');
        $this->addSql('DROP TABLE IF EXISTS utilisateurs_services');
        $this->addSql('DROP TABLE IF EXISTS utilisateurs_partages_partages');
        $this->addSql('DROP TABLE IF EXISTS utilisateurs_partages');
        $this->addSql('DROP TABLE IF EXISTS utilisateurs_desktop_desktop_conf');
        $this->addSql('DROP TABLE IF EXISTS utilisateurs_desktop');
        $this->addSql('DROP TABLE IF EXISTS utilisateurs_applications_applications');
        $this->addSql('DROP TABLE IF EXISTS utilisateurs_applications');
        $this->addSql('DROP TABLE IF EXISTS utilisateurs');
        $this->addSql('DROP TABLE IF EXISTS token');
        $this->addSql('DROP TABLE IF EXISTS sshkey');
        $this->addSql('DROP TABLE IF EXISTS services');
        $this->addSql('DROP TABLE IF EXISTS serveur_statut');
        $this->addSql('DROP TABLE IF EXISTS serveurs_tse_services');
        $this->addSql('DROP TABLE IF EXISTS serveurs_tse');
        $this->addSql('DROP TABLE IF EXISTS serveurs');
        $this->addSql('DROP TABLE IF EXISTS printer_ordinateur');
        $this->addSql('DROP TABLE IF EXISTS printer');
        $this->addSql('DROP TABLE IF EXISTS partages');
        $this->addSql('DROP TABLE IF EXISTS os');
        $this->addSql('DROP TABLE IF EXISTS ordinateur_utilisateurs');
        $this->addSql('DROP TABLE IF EXISTS ordinateur_services');
        $this->addSql('DROP TABLE IF EXISTS ordinateur');
        $this->addSql('DROP TABLE IF EXISTS office_place');
        $this->addSql('DROP TABLE IF EXISTS log');
        $this->addSql('DROP TABLE IF EXISTS ipsite');
        $this->addSql('DROP TABLE IF EXISTS imprimantes_pilotes');
        $this->addSql('DROP TABLE IF EXISTS imprimantes_modeles');
        $this->addSql('DROP TABLE IF EXISTS gestions_rep');
        $this->addSql('DROP TABLE IF EXISTS fincance_non_ad');
        $this->addSql('DROP TABLE IF EXISTS desktop_conf_services');
        $this->addSql('DROP TABLE IF EXISTS desktop_conf');
        $this->addSql('DROP TABLE IF EXISTS debsmultirem_debs');
        $this->addSql('DROP TABLE IF EXISTS debsmultirem');
        $this->addSql('DROP TABLE IF EXISTS debs');
        $this->addSql('DROP TABLE IF EXISTS certificate');
        $this->addSql('DROP TABLE IF EXISTS applications_services');
        $this->addSql('DROP TABLE IF EXISTS applications');
        $this->addSql('SET FOREIGN_KEY_CHECKS = 1');
    }
}
