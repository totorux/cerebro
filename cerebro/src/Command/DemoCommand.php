<?php

namespace App\Command;

use App\Service\DonneesDemo;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Charge les données de démonstration (collectivité fictive « Communauté du Val de Brume ») dans une base vide.
 * Refuse toute base qui contient déjà des utilisateurs, postes, imprimantes, partages, applications, OS ou sites.
 *
 *   docker exec -u www-data cerebro-webapp-git php /var/www/cerebro/bin/console cerebro:demo
 *
 * EN: loads the demo data (fictitious "Communauté du Val de Brume") into an empty database; refuses any database
 *     that already holds users, computers, printers, shares, applications, OS or sites.
 */
#[AsCommand(name: 'cerebro:demo', description: 'Loads the demo data (fictitious organisation) into an empty database')]
class DemoCommand extends Command
{
    public function __construct(private readonly DonneesDemo $demo)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('graine', null, InputOption::VALUE_REQUIRED, 'Graine du tirage (mêmes données pour la même graine) / Random seed', '42');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (!$this->demo->baseVide()) {
            $io->error([
                'La base contient déjà des données : la démonstration ne se charge que dans une base vide.',
                'EN: the database already holds data: the demo only loads into an empty database.',
            ]);

            return Command::FAILURE;
        }
        if ($input->isInteractive() && !$io->confirm('Charger les données de démonstration (organisation fictive) dans cette base ?', false)) {
            $io->note('Rien n\'a été chargé. / Nothing was loaded.');

            return Command::SUCCESS;
        }

        $nombres = $this->demo->charger((int) $input->getOption('graine'));
        $io->table(['Type', 'Nombre'], array_map(fn ($k, $v) => [$k, $v], array_keys($nombres), $nombres));
        $io->success(sprintf('Données de démonstration chargées. Exemple : utilisateur %s, poste %s. / Demo data loaded.', DonneesDemo::LOGIN_EXEMPLE, DonneesDemo::POSTE_EXEMPLE));

        return Command::SUCCESS;
    }
}
