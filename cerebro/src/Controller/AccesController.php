<?php

namespace App\Controller;

use App\Entity\Compte;
use App\Entity\GroupeAcces;
use App\Form\CompteType;
use App\Form\GroupeAccesType;
use App\Repository\CompteRepository;
use App\Repository\GroupeAccesRepository;
use App\Security\Outils;
use App\Service\ActionLogger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Comptes Cerebro et groupes internes (outil « acces »).
 * Le contrôle des droits (consultation / modification) est fait par ControleAccesOutilsSubscriber.
 *
 * Garde-fous : seul un super administrateur peut créer, modifier ou supprimer un super
 * administrateur ; on ne peut ni supprimer ni désactiver son propre compte ; il reste
 * toujours au moins un super administrateur actif.
 */
#[Route(path: '/admin/acces')]
class AccesController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ActionLogger $journal,
        private readonly TranslatorInterface $translator,
        #[Autowire('%cerebro.auth_mode%')] private readonly string $modeAuth,
    ) {
    }

    // ------------------------------------------------------------------ Comptes

    #[Route(path: '/comptes/', name: 'acces_compte_index', methods: ['GET'])]
    public function comptes(CompteRepository $comptes): Response
    {
        return $this->render('acces/compte_index.html.twig', [
            'comptes' => $comptes->findTousTries(),
            'mode' => strtolower(trim($this->modeAuth)) ?: 'ldap',
        ]);
    }

    #[Route(path: '/comptes/new', name: 'acces_compte_new', methods: ['GET', 'POST'])]
    public function nouveauCompte(Request $request, UserPasswordHasherInterface $hasher): Response
    {
        $compte = new Compte();
        $form = $this->createForm(CompteType::class, $compte, [
            'creation' => true,
            'super_admin_modifiable' => $this->estSuperAdmin(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $motDePasse = (string) $form->get('nouveauMotDePasse')->getData();
            if ($compte->isLocal() && $motDePasse === '') {
                $form->get('nouveauMotDePasse')->get('first')->addError(new FormError($this->t('Mot de passe obligatoire pour un compte local.')));
            }
            if ($form->isValid()) {
                $compte->setMotDePasse($compte->isLocal() ? $hasher->hashPassword($compte, $motDePasse) : null);
                $this->em->persist($compte);
                $this->em->flush();
                $this->journal->log('Création du compte %identifiant%', 'Comptes Cerebro', $this->resume($compte), ['%identifiant%' => $compte->getIdentifiant()]);
                $this->addFlash('success', $this->t('Compte %identifiant% créé.', ['%identifiant%' => $compte->getIdentifiant()]));

                return $this->redirectToRoute('acces_compte_index');
            }
        }

        return $this->render('acces/compte_form.html.twig', ['form' => $form, 'compte' => $compte, 'creation' => true]);
    }

    #[Route(path: '/comptes/{id}/edit', name: 'acces_compte_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function modifierCompte(Request $request, Compte $compte, UserPasswordHasherInterface $hasher, CompteRepository $comptes): Response
    {
        if ($compte->isSuperAdmin() && !$this->estSuperAdmin()) {
            $this->addFlash('danger', $this->t('Seul un super administrateur peut modifier un super administrateur.'));

            return $this->redirectToRoute('acces_compte_index');
        }
        $etaitSuperAdminActif = $compte->isSuperAdmin() && $compte->isActif();
        $form = $this->createForm(CompteType::class, $compte, ['super_admin_modifiable' => $this->estSuperAdmin()]);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            if ($this->estMoi($compte) && !$compte->isActif()) {
                $form->get('actif')->addError(new FormError($this->t('Vous ne pouvez pas désactiver votre propre compte.')));
            }
            if ($etaitSuperAdminActif && !($compte->isSuperAdmin() && $compte->isActif()) && $comptes->compterSuperAdminsActifs() <= 1) {
                $form->addError(new FormError($this->t('Il doit rester au moins un super administrateur actif.')));
            }
            $motDePasse = (string) $form->get('nouveauMotDePasse')->getData();
            if ($motDePasse !== '' && !$compte->isLocal()) {
                $form->get('nouveauMotDePasse')->get('first')->addError(new FormError($this->t('Le mot de passe d\'un compte AD se change dans l\'annuaire.')));
            }
            if ($form->isValid()) {
                if ($motDePasse !== '') {
                    $compte->setMotDePasse($hasher->hashPassword($compte, $motDePasse));
                }
                $this->em->flush();
                $this->journal->log('Modification du compte %identifiant%', 'Comptes Cerebro', $this->resume($compte) . ($motDePasse !== '' ? ', mot de passe changé' : ''), ['%identifiant%' => $compte->getIdentifiant()]);
                $this->addFlash('success', $this->t('Compte %identifiant% enregistré.', ['%identifiant%' => $compte->getIdentifiant()]));

                return $this->redirectToRoute('acces_compte_index');
            }
            // Formulaire refusé : on ne garde pas les modifications en mémoire
            $this->em->refresh($compte);
        }

        return $this->render('acces/compte_form.html.twig', ['form' => $form, 'compte' => $compte, 'creation' => false]);
    }

    #[Route(path: '/comptes/{id}/delete', name: 'acces_compte_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function supprimerCompte(Request $request, Compte $compte, CompteRepository $comptes): Response
    {
        if (!$this->isCsrfTokenValid('supprimer_compte' . $compte->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', $this->t('Jeton de sécurité invalide : recommencez.'));
        } elseif ($this->estMoi($compte)) {
            $this->addFlash('danger', $this->t('Vous ne pouvez pas supprimer votre propre compte.'));
        } elseif ($compte->isSuperAdmin() && !$this->estSuperAdmin()) {
            $this->addFlash('danger', $this->t('Seul un super administrateur peut supprimer un super administrateur.'));
        } elseif ($compte->isSuperAdmin() && $compte->isActif() && $comptes->compterSuperAdminsActifs() <= 1) {
            $this->addFlash('danger', $this->t('Il doit rester au moins un super administrateur actif.'));
        } else {
            $identifiant = $compte->getIdentifiant();
            $this->em->remove($compte);
            $this->em->flush();
            $this->journal->log('Suppression du compte %identifiant%', 'Comptes Cerebro', null, ['%identifiant%' => $identifiant]);
            $this->addFlash('success', $this->t('Compte %identifiant% supprimé.', ['%identifiant%' => $identifiant]));
        }

        return $this->redirectToRoute('acces_compte_index');
    }

    // ------------------------------------------------------------------ Groupes

    #[Route(path: '/groupes/', name: 'acces_groupe_index', methods: ['GET'])]
    public function groupes(GroupeAccesRepository $groupes): Response
    {
        return $this->render('acces/groupe_index.html.twig', [
            'groupes' => $groupes->findTousTries(),
        ]);
    }

    #[Route(path: '/groupes/new', name: 'acces_groupe_new', methods: ['GET', 'POST'])]
    public function nouveauGroupe(Request $request): Response
    {
        return $this->formulaireGroupe($request, new GroupeAcces(), true);
    }

    #[Route(path: '/groupes/{id}/edit', name: 'acces_groupe_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function modifierGroupe(Request $request, GroupeAcces $groupe): Response
    {
        return $this->formulaireGroupe($request, $groupe, false);
    }

    #[Route(path: '/groupes/{id}/delete', name: 'acces_groupe_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function supprimerGroupe(Request $request, GroupeAcces $groupe): Response
    {
        if (!$this->isCsrfTokenValid('supprimer_groupe' . $groupe->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', $this->t('Jeton de sécurité invalide : recommencez.'));
        } else {
            $nom = $groupe->getNom();
            foreach ($groupe->getComptes() as $compte) {
                $compte->removeGroupe($groupe);
            }
            $this->em->remove($groupe);
            $this->em->flush();
            $this->journal->log('Suppression du groupe %nom%', 'Comptes Cerebro', null, ['%nom%' => $nom]);
            $this->addFlash('success', $this->t('Groupe %nom% supprimé.', ['%nom%' => $nom]));
        }

        return $this->redirectToRoute('acces_groupe_index');
    }

    private function formulaireGroupe(Request $request, GroupeAcces $groupe, bool $creation): Response
    {
        $form = $this->createForm(GroupeAccesType::class, $groupe);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if ($creation) {
                $this->em->persist($groupe);
            }
            $this->em->flush();
            // Format court : outil:M (modification) / outil:C (consultation)
            $droits = array_map(static fn ($o, $n) => $o . ':' . ($n === Outils::MODIFICATION ? 'M' : 'C'), array_keys($groupe->getDroits()), $groupe->getDroits());
            $this->journal->log($creation ? 'Création du groupe %nom%' : 'Modification du groupe %nom%', 'Comptes Cerebro', implode(' ', $droits) ?: 'aucun droit', ['%nom%' => $groupe->getNom()]);
            $this->addFlash('success', $this->t('Groupe %nom% enregistré.', ['%nom%' => $groupe->getNom()]));

            return $this->redirectToRoute('acces_groupe_index');
        }

        return $this->render('acces/groupe_form.html.twig', [
            'form' => $form,
            'groupe' => $groupe,
            'creation' => $creation,
        ]);
    }

    // ------------------------------------------------------------------ Outils

    private function estSuperAdmin(): bool
    {
        $moi = $this->getUser();

        return $moi instanceof Compte && $moi->isSuperAdmin();
    }

    private function estMoi(Compte $compte): bool
    {
        $moi = $this->getUser();

        return $moi instanceof Compte && $moi->getId() === $compte->getId();
    }

    private function resume(Compte $compte): string
    {
        // Journal : enregistré en français (texte de référence), traduit à l'affichage
        return strtr('%type%, %etat%%super%, groupes : %groupes%', [
            '%type%' => $compte->isLocal() ? 'local' : 'AD',
            '%etat%' => $compte->isActif() ? 'actif' : 'désactivé',
            '%super%' => $compte->isSuperAdmin() ? ', super administrateur' : '',
            '%groupes%' => implode(', ', $compte->getGroupes()->map(static fn (GroupeAcces $g) => $g->getNom())->toArray()) ?: 'aucun',
        ]);
    }

    /** Traduction dans la langue de l'utilisateur (messages, journal) */
    private function t(string $texte, array $parametres = []): string
    {
        return $this->translator->trans($texte, $parametres);
    }
}
