<?php

namespace App\Controller;

use App\Entity\Compte;
use App\Form\MotDePasseType;
use App\Service\ActionLogger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Changement de son mot de passe (comptes locaux ; un compte AD le change dans l'annuaire). */
#[IsGranted('ROLE_USER')]
class MonCompteController extends AbstractController
{
    #[Route(path: '/mon-compte/mot-de-passe', name: 'mon_compte_mot_de_passe', methods: ['GET', 'POST'])]
    public function motDePasse(Request $request, UserPasswordHasherInterface $hasher, EntityManagerInterface $em, ActionLogger $journal, TranslatorInterface $translator): Response
    {
        $compte = $this->getUser();
        if (!$compte instanceof Compte || !$compte->isLocal()) {
            $this->addFlash('info', $translator->trans('Le mot de passe d\'un compte AD se change dans l\'annuaire (Windows / Active Directory).'));

            return $this->redirectToRoute('accueil');
        }

        $form = $this->createForm(MotDePasseType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $compte->setMotDePasse($hasher->hashPassword($compte, (string) $form->get('nouveau')->getData()));
            $em->flush();
            $journal->log('Changement de son mot de passe', 'Comptes Cerebro');
            $this->addFlash('success', $translator->trans('Mot de passe changé.'));

            return $this->redirectToRoute('accueil');
        }

        return $this->render('acces/mot_de_passe.html.twig', ['form' => $form]);
    }
}
