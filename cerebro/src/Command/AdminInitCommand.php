<?php

namespace App\Command;

use App\Entity\Compte;
use App\Repository\CompteRepository;
use App\Security\PolitiqueMotDePasse;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Premier administrateur global, lancé par l'entrypoint à chaque démarrage du conteneur.
 *
 * Variables d'environnement (lues ici, jamais écrites dans .env.local ni dans les journaux) :
 *   CEREBRO_ADMIN_LOGIN           identifiant (vide : rien à faire)
 *   CEREBRO_ADMIN_PASSWORD        mot de passe, pour un compte local (modes local et mixte),
 *                                 conforme à PolitiqueMotDePasse (CEREBRO_PASSWORD_MIN_LENGTH caractères,
 *                                 un chiffre, un caractère spécial)
 *   CEREBRO_ADMIN_NOM             nom affiché (facultatif)
 *   CEREBRO_ADMIN_RESET_PASSWORD  1 : remet le mot de passe à CEREBRO_ADMIN_PASSWORD
 *                                 (mot de passe perdu ; remettre à 0 ensuite)
 *
 * Compte absent : il est créé super administrateur (local en modes local et mixte,
 * AD en mode ldap). Compte présent : il redevient actif et super administrateur ;
 * son mot de passe n'est pas modifié, sauf avec CEREBRO_ADMIN_RESET_PASSWORD=1.
 */
#[AsCommand(name: 'cerebro:admin:init', description: 'Creates or restores the first global administrator (CEREBRO_ADMIN_* variables)')]
class AdminInitCommand extends Command
{
    public function __construct(
        private readonly CompteRepository $comptes,
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly ValidatorInterface $validator,
        private readonly PolitiqueMotDePasse $politique,
        #[Autowire('%cerebro.auth_mode%')] private readonly string $modeAuth,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $mode = strtolower(trim($this->modeAuth)) ?: 'ldap';
        $login = trim((string) getenv('CEREBRO_ADMIN_LOGIN'));
        $motDePasse = (string) getenv('CEREBRO_ADMIN_PASSWORD');
        $nom = trim((string) getenv('CEREBRO_ADMIN_NOM'));
        $reinitialiser = in_array(strtolower(trim((string) getenv('CEREBRO_ADMIN_RESET_PASSWORD'))), ['1', 'true', 'oui', 'yes'], true);

        if ($login === '') {
            if ($mode !== 'ldap' && $this->comptes->compterSuperAdminsActifs() === 0) {
                $io->warning("No active super administrator and CEREBRO_ADMIN_LOGIN is empty: nobody will be able to manage the accounts in $mode mode.");
            }

            return Command::SUCCESS;
        }

        $compte = $this->comptes->findOneByIdentifiant($login);
        if ($compte === null) {
            $local = $mode !== 'ldap';
            if ($local && ($erreurs = $this->erreursMotDePasse($motDePasse)) !== []) {
                $io->error(array_merge([sprintf('CEREBRO_ADMIN_PASSWORD rejected for creating the local account %s:', $login)], $erreurs));

                return Command::FAILURE;
            }
            $compte = (new Compte())
                ->setIdentifiant($login)
                ->setSource($local ? Compte::SOURCE_LOCAL : Compte::SOURCE_AD)
                ->setNom($nom !== '' ? $nom : null)
                ->setSuperAdmin(true)
                ->setActif(true);
            if ($local) {
                $compte->setMotDePasse($this->hasher->hashPassword($compte, $motDePasse));
            }
            $this->em->persist($compte);
            $this->em->flush();
            $io->success(sprintf('Global administrator %s created (%s account).', $compte->getIdentifiant(), $local ? 'local' : 'AD'));

            return Command::SUCCESS;
        }

        $changements = [];
        if (!$compte->isSuperAdmin()) {
            $compte->setSuperAdmin(true);
            $changements[] = 'super administrator';
        }
        if (!$compte->isActif()) {
            $compte->setActif(true);
            $changements[] = 'reactivated';
        }
        if ($reinitialiser) {
            if (!$compte->isLocal()) {
                $io->warning(sprintf('CEREBRO_ADMIN_RESET_PASSWORD ignored: %s is an AD account (password in the directory).', $compte->getIdentifiant()));
            } elseif (($erreurs = $this->erreursMotDePasse($motDePasse)) !== []) {
                $io->error(array_merge(['CEREBRO_ADMIN_PASSWORD rejected:'], $erreurs));

                return Command::FAILURE;
            } else {
                $compte->setMotDePasse($this->hasher->hashPassword($compte, $motDePasse));
                $changements[] = 'password reset';
            }
        }
        if ($changements !== []) {
            $this->em->flush();
            $io->success(sprintf('Global administrator %s: %s.', $compte->getIdentifiant(), implode(', ', $changements)));
        } else {
            $io->writeln(sprintf('Global administrator %s: already in place.', $compte->getIdentifiant()));
        }

        return Command::SUCCESS;
    }

    /** @return string[] motifs de refus du mot de passe (vide : conforme) */
    private function erreursMotDePasse(string $motDePasse): array
    {
        $erreurs = [];
        foreach ($this->validator->validate($motDePasse, $this->politique->contraintes()) as $violation) {
            $erreurs[] = '- ' . $violation->getMessage();
        }

        return $erreurs;
    }
}
