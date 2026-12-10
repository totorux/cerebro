<?php

namespace App\Command;

use Doctrine\DBAL\Connection;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Version\ExecutionResult;
use Doctrine\Migrations\Version\Direction;
use Doctrine\Migrations\Version\Version;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Reprise de l'historique des migrations de l'ancienne version de Cerebro (Symfony 4.4 / Migrations 2).
 *
 * L'ancienne version notait ses migrations dans la table « migration_versions ». La nouvelle version
 * repart d'une migration de référence (BASELINE) qui décrit le schéma complet tel qu'il était après la
 * dernière migration de l'ancienne version (LAST_LEGACY_VERSION).
 *
 * Cas traités (lancé par l'entrypoint avant doctrine:migrations:migrate, sans danger à chaque démarrage) :
 *  - base vide (nouvelle installation)          : rien à faire, migrate créera tout ;
 *  - référence déjà notée                       : rien à faire ;
 *  - ancienne base à jour (LAST_LEGACY_VERSION) : la référence est notée comme exécutée et l'ancienne
 *                                                 table est renommée archive_migration_versions ;
 *  - ancienne base pas à jour, ou état inconnu  : arrêt avec explication, aucune modification.
 */
#[AsCommand(
    name: 'cerebro:migrations:reprise',
    description: 'Takes over the migration history of the previous Cerebro version (Symfony 4.4)',
)]
class MigrationsRepriseCommand extends Command
{
    public const BASELINE = 'DoctrineMigrations\\Version20261101000000';
    public const LAST_LEGACY_VERSION = '20261012100000';
    private const LEGACY_TABLE = 'migration_versions';
    private const LEGACY_ARCHIVE_TABLE = 'archive_migration_versions';

    public function __construct(
        private readonly Connection $connection,
        #[Autowire(service: 'doctrine.migrations.dependency_factory')]
        private readonly DependencyFactory $dependencyFactory,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $schemaManager = $this->connection->createSchemaManager();
        $tables = $schemaManager->listTableNames();

        $storage = $this->dependencyFactory->getMetadataStorage();
        $storage->ensureInitialized();

        $baseline = new Version(self::BASELINE);
        if ($storage->getExecutedMigrations()->hasMigration($baseline)) {
            $io->writeln('Migrations: history already taken over, nothing to do.');
            return Command::SUCCESS;
        }

        $storageTable = $this->dependencyFactory->getConfiguration()->getMetadataStorageConfiguration()->getTableName();
        $applicationTables = array_filter(
            $tables,
            static fn (string $t) => $t !== $storageTable && !str_starts_with($t, 'archive_') && $t !== self::LEGACY_TABLE
        );

        if (!in_array(self::LEGACY_TABLE, $tables, true)) {
            if ($applicationTables === []) {
                $io->writeln('Migrations: empty database (new installation), the schema will be created by the migrations.');
                return Command::SUCCESS;
            }
            $io->error(sprintf(
                "The database already contains tables (%s...) but neither the history of the previous version (%s) nor the baseline migration. "
                . "Its state cannot be determined: nothing was changed.",
                implode(', ', array_slice($applicationTables, 0, 5)),
                self::LEGACY_TABLE
            ));
            return Command::FAILURE;
        }

        $legacyVersions = $this->connection->fetchFirstColumn(
            sprintf('SELECT version FROM %s ORDER BY version', self::LEGACY_TABLE)
        );
        if (!in_array(self::LAST_LEGACY_VERSION, $legacyVersions, true)) {
            $io->error(sprintf(
                "The database is not up to date with the previous Cerebro version: last recorded migration %s, expected %s. "
                . "First redeploy the previous image so that it applies its migrations, then start the new one again.",
                $legacyVersions === [] ? '(none)' : end($legacyVersions),
                self::LAST_LEGACY_VERSION
            ));
            return Command::FAILURE;
        }

        // La référence décrit exactement ce schéma : on la note comme exécutée sans la jouer
        $result = new ExecutionResult($baseline, Direction::UP, new \DateTimeImmutable());
        $storage->complete($result);

        if (!in_array(self::LEGACY_ARCHIVE_TABLE, $tables, true)) {
            $this->connection->executeStatement(sprintf(
                'RENAME TABLE %s TO %s',
                self::LEGACY_TABLE,
                self::LEGACY_ARCHIVE_TABLE
            ));
        }

        $io->success(sprintf(
            "History taken over: %d migrations of the previous version, baseline %s recorded as executed, "
            . "old table renamed %s.",
            count($legacyVersions),
            self::BASELINE,
            self::LEGACY_ARCHIVE_TABLE
        ));

        return Command::SUCCESS;
    }
}
