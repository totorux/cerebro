<?php

namespace App\Controller;

use App\Entity\Compte;
use App\EventSubscriber\LangueSubscriber;
use App\Service\Langues;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Changement de langue : enregistré dans le compte connecté (retrouvé à chaque connexion)
 * et dans la session (page de connexion). Retour à la page d'origine.
 */
class LangueController extends AbstractController
{
    #[Route(path: '/langue/{langue}', name: 'changer_langue', methods: ['GET'], requirements: ['langue' => '[a-z]{2}'])]
    public function changer(string $langue, Request $request, Langues $langues, EntityManagerInterface $em): RedirectResponse
    {
        $code = $langues->normaliser($langue);
        if ($code !== null) {
            $request->getSession()->set(LangueSubscriber::SESSION, $code);
            $compte = $this->getUser();
            if ($compte instanceof Compte && $compte->getLangue() !== $code) {
                $compte->setLangue($code);
                $em->flush();
            }
        }

        // Retour à la page précédente, seulement sur ce même site
        $retour = (string) $request->headers->get('referer');
        if ($retour !== '' && parse_url($retour, PHP_URL_HOST) === $request->getHost()) {
            return new RedirectResponse($retour);
        }

        return $this->redirectToRoute($this->getUser() ? 'accueil' : 'login');
    }
}
