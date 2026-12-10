<?php

namespace App\Controller;

use Doctrine\Persistence\ManagerRegistry;
use App\Entity\Utilisateurs;
use App\Entity\Vpn;

use App\Form\UtilisateursType;
use App\Repository\UtilisateursRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Service\ActionLogger; // Pour Log
use App\Service\MotDePasseChangement;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
#[Route(path: '/admin/utilisateurs')]
class UtilisateursController extends AbstractController
{
    use \App\Controller\Traits\TraductionTrait;

    public function __construct(private readonly ManagerRegistry $managerRegistry)
    {
    }

    #[Route(path: '/', name: 'utilisateurs_index', methods: ['GET'])]
    public function index(UtilisateursRepository $utilisateursRepository): Response
    {
        return $this->render('utilisateurs/index.html.twig', [
            'utilisateurs' => $utilisateursRepository->findBy([], ['Login' => 'ASC']),
        ]);
    }

    #[Route(path: '/new', name: 'utilisateurs_new', methods: ['GET', 'POST'])]
    public function new(Request $request, ActionLogger $logger, MotDePasseChangement $mdp): Response
    {
        $utilisateur = new Utilisateurs();
        $form = $this->createForm(UtilisateursType::class, $utilisateur);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->changementMotDePasse($form, $utilisateur, $mdp, $logger)) {
            $entityManager = $this->managerRegistry->getManager();
            $entityManager->persist($utilisateur);
            // Debut log
            $log_login = $utilisateur->getLogin();
            $log_nom = $utilisateur->getNom();
            $attNames = [];
            foreach ($utilisateur->getService() as $attr) {
                $attNames[] = $attr->getNom();
            }
            $log_groupe = implode(', ', $attNames);
            if ($utilisateur->getPartagePerso() == 1) {
                $log_partage = "Partage perso actif";
            }
            else {
                $log_partage = "Partage perso NON actif";
            }
            $logger->logf(
                'Ajout',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des utilisateurs', 'Utilisateur : %s %s : %s %s', $log_login, $log_nom, $log_groupe, $log_partage);
            // Fin log
            $entityManager->flush();

            return $this->redirectToRoute('utilisateurs_index');
        }

        return $this->render('utilisateurs/new.html.twig', [
            'utilisateur' => $utilisateur,
            'form' => $form->createView(),
            'etat_mdp' => null,
        ]);
    }

    #[Route(path: '/{id}', name: 'utilisateurs_show', methods: ['GET'])]
    public function show(Utilisateurs $utilisateur): Response
    {
        $id_utilisateur=$utilisateur->getId();
        $repo_vpn = $this->managerRegistry->getRepository(Vpn::class);
        $chk = $repo_vpn->findOneBy(array('IdUtilisateurs' => $id_utilisateur));
        $vpn_id = 0;
        if (!empty($chk)){
          $vpn_id = $chk->getId();
        }
        return $this->render('utilisateurs/show.html.twig', [
            'utilisateur' => $utilisateur,
            'vpn_id' => $vpn_id,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'utilisateurs_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Utilisateurs $utilisateur, ActionLogger $logger, MotDePasseChangement $mdp): Response
    {
        $form = $this->createForm(UtilisateursType::class, $utilisateur);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->changementMotDePasse($form, $utilisateur, $mdp, $logger)) {
            // Debut log
            $log_login = $utilisateur->getLogin();
            $log_nom = $utilisateur->getNom();
            $attNames = [];
            foreach ($utilisateur->getService() as $attr) {
                $attNames[] = $attr->getNom();
            }
            $log_groupe = implode(', ', $attNames);
            if ($utilisateur->getPartagePerso() == 1) {
                $log_partage = "Partage perso actif";
            }
            else {
                $log_partage = "Partage perso NON actif";
            }
            $logger->logf(
                'Modification',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des utilisateurs', 'Utilisateur : %s %s : %s %s', $log_login, $log_nom, $log_groupe, $log_partage);
            // Fin log
            $this->managerRegistry->getManager()->flush();

            return $this->redirectToRoute('utilisateurs_index', [
                'id' => $utilisateur->getId(),
            ]);
        }

        // État de la base externe pour ce login (affiché sous « Changement de mot de passe »)
        // EN: external database state for this login (shown under "Password change")
        $externe = $mdp->sourceExterne((string) $utilisateur->getLogin());

        return $this->render('utilisateurs/edit.html.twig', [
            'utilisateur' => $utilisateur,
            'form' => $form->createView(),
            'etat_mdp' => [
                'externe_ok' => $externe['raison'] === null,
                'raison' => $externe['raison'] !== null ? MotDePasseChangement::libelleRaison($externe['raison']) : null,
            ],
        ]);
    }

    /**
     * Changement manuel du mot de passe à l'enregistrement de la fiche : base externe vérifiée (configurée,
     * joignable, mots de passe présents) ; sinon avertissement et saisie de l'admin (actuel + nouveau), chiffrée.
     * Renvoie false (erreur sur le formulaire) si la saisie manque ou est incorrecte.
     * EN: manual password change when the record is saved: external database checked; otherwise warning and
     *     admin entry (current + new), encrypted. Returns false (form error) when the entry is missing or invalid.
     */
    private function changementMotDePasse(FormInterface $form, Utilisateurs $u, MotDePasseChangement $mdp, ActionLogger $logger): bool
    {
        $login = (string) $u->getLogin();
        if (!$u->getNvMdp()) {
            if ($u->getMdpChangement() !== null) {
                $mdp->effacerSaisie($u);
                $logger->logf('Modification', 'Gestion des utilisateurs', 'Utilisateur : %s : changement de mot de passe annulé, saisie effacée', $login);
            }

            return true;
        }
        $externe = $mdp->sourceExterne($login);
        if ($externe['raison'] === null) {
            if ($u->getMdpChangement() !== null) {
                $mdp->effacerSaisie($u);
            }
            $logger->logf('Modification', 'Gestion des utilisateurs', 'Utilisateur : %s : changement de mot de passe demandé (mots de passe de la base externe)', $login);

            return true;
        }

        $raison = MotDePasseChangement::libelleRaison($externe['raison']);
        $actuel = (string) $form->get('MdpActuel')->getData();
        $nouveau = (string) $form->get('MdpNouveau')->getData();
        $confirmation = (string) $form->get('MdpConfirmation')->getData();
        if ($actuel === '' && $nouveau === '' && $confirmation === '' && $mdp->saisie($u) !== null) {
            // Saisie précédente gardée (en attente d'un poste) / Previous entry kept (waiting for a computer)
            return true;
        }
        $erreur = MotDePasseChangement::erreurSaisie($actuel, $nouveau, $confirmation);
        if ($erreur !== null) {
            $form->get('MdpNouveau')->addError(new FormError($this->t($erreur)));
            $this->addFlash('warning', $this->t('Changement de mot de passe : %raison%. Saisissez le mot de passe actuel et le nouveau.', ['%raison%' => $raison]));

            return false;
        }
        $mdp->enregistrerSaisie($u, $actuel, $nouveau);
        $this->addFlash('warning', $this->t('Changement de mot de passe : %raison%. Mots de passe saisis enregistrés (chiffrés) jusqu\'à leur application sur le poste.', ['%raison%' => $raison]));
        $logger->logf('Modification', 'Gestion des utilisateurs', 'Utilisateur : %s : changement de mot de passe demandé (saisie manuelle, %s%s)',
            $login, $raison, $externe['detail'] !== '' ? ' : ' . $externe['detail'] : '');

        return true;
    }

    #[Route(path: '/{id}', name: 'utilisateurs_delete', methods: ['DELETE'])]
    public function delete(Request $request, Utilisateurs $utilisateur, ActionLogger $logger): Response
    {
        if ($this->isCsrfTokenValid('delete'.$utilisateur->getId(), $request->request->get('_token'))) {
            $entityManager = $this->managerRegistry->getManager();
            // Debut log
            $log_login = $utilisateur->getLogin();
            $log_nom = $utilisateur->getNom();
            $attNames = [];
            foreach ($utilisateur->getService() as $attr) {
                $attNames[] = $attr->getNom();
            }
            $log_groupe = implode(', ', $attNames);
            if ($utilisateur->getPartagePerso() == 1) {
                $log_partage = "Partage perso actif";
            }
            else {
                $log_partage = "Partage perso NON actif";
            }
            $logger->logf(
                'Suppression',            // action : Ajout, Modification, Suppression, Mise à jour
                'Gestion des utilisateurs', 'Utilisateur : %s %s : %s %s', $log_login, $log_nom, $log_groupe, $log_partage);
            // Fin log
            $entityManager->remove($utilisateur);
            $entityManager->flush();
        }

        return $this->redirectToRoute('utilisateurs_index');
    }
}
