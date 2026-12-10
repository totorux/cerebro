<?php

namespace App\Command;

use App\Service\CerebroKeys;
use App\Service\DistributionPreparation;
use App\Service\WarmNightlyStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Entretien quotidien du journal général (cron, utilisateur www-data) :
 *   1. recopie les événements pas encore journalisés (bilans de vérification des distributions, clés et certificats),
 *      même si personne n'a ouvert les pages concernées ;
 *   2. supprime les entrées plus anciennes que la rétention (JOURNAL_RETENTION_JOURS, 0 = conservation illimitée).
 *
 * EN: daily maintenance of the general log: copies pending events (distribution check reports, keys and certificates),
 *     then deletes entries older than the retention (JOURNAL_RETENTION_JOURS, 0 = keep forever).
 *
 *   php bin/console cerebro:journal:purger --jours=365 [--dry-run]
 */
#[AsCommand(name: 'cerebro:journal:purger', description: 'Journal général : recopie des événements en attente et rétention')]
class JournalPurgerCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DistributionPreparation $preparation,
        private readonly CerebroKeys $cles,
        private readonly WarmNightlyStatus $nuit,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('jours', null, InputOption::VALUE_REQUIRED, 'Rétention en jours (0 = illimitée) / retention in days (0 = unlimited)', '365')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Compte sans supprimer / count without deleting');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $recopies = 0;
        foreach ([fn () => $this->preparation->synchroniserJournal(), fn () => $this->cles->synchroniserJournal(), fn () => $this->nuit->synchroniserJournal()] as $sync) {
            try {
                $recopies += $sync();
            } catch (\Throwable $e) {
                $output->writeln('<comment>sync: ' . $e->getMessage() . '</comment>');
            }
        }
        $output->writeln(sprintf('Événements recopiés / events copied: %d', $recopies));

        $jours = (string) $input->getOption('jours');
        if (!ctype_digit($jours)) {
            $output->writeln('<error>--jours : nombre entier attendu / integer expected</error>');

            return Command::INVALID;
        }
        if ((int) $jours === 0) {
            $output->writeln('Rétention illimitée : aucune suppression / unlimited retention: nothing deleted');

            return Command::SUCCESS;
        }
        $limite = new \DateTimeImmutable('-' . (int) $jours . ' days');
        if ($input->getOption('dry-run')) {
            $n = (int) $this->em->createQuery('SELECT COUNT(l.id) FROM App\Entity\Log l WHERE l.Date < :limite')
                ->setParameter('limite', $limite)->getSingleScalarResult();
            $output->writeln(sprintf('%d entrée(s) seraient supprimées (avant le %s) / would be deleted', $n, $limite->format('Y-m-d H:i')));

            return Command::SUCCESS;
        }
        $n = (int) $this->em->createQuery('DELETE FROM App\Entity\Log l WHERE l.Date < :limite')->setParameter('limite', $limite)->execute();
        $output->writeln(sprintf('%d entrée(s) supprimée(s), antérieures au %s (rétention %d jours) / deleted', $n, $limite->format('Y-m-d H:i'), (int) $jours));

        return Command::SUCCESS;
    }
}
