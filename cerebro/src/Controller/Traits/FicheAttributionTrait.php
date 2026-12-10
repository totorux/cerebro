<?php

namespace App\Controller\Traits;

use App\Entity\Applications;
use App\Entity\Partages;
use App\Entity\ServeursTSE;
use App\Form\AttributionUtilisateursType;
use App\Service\ActionLogger;
use App\Service\AttributionUtilisateurs;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fiche d'un partage, d'une application ou d'un serveur TSE : caractéristiques à gauche, attribution aux
 * utilisateurs à droite. Chaque ajout et chaque retrait est journalisé ; les utilisateurs ne sont jamais supprimés.
 * À utiliser avec TraductionTrait.
 * EN: page of a share, application or TSE server: details on the left, user assignment on the right.
 */
trait FicheAttributionTrait
{
    private function ficheAttribution(
        Request $request,
        Partages|Applications|ServeursTSE $ressource,
        AttributionUtilisateurs $attribution,
        ActionLogger $logger,
        string $template,
        string $route,
        string $module,
        string $libelle,
    ): Response {
        $avant = [];
        foreach ($attribution->directs($ressource) as $u) {
            $avant[$u->getId()] = $u;
        }
        $form = $this->createForm(AttributionUtilisateursType::class, ['utilisateurs' => array_values($avant)]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $apres = [];
            foreach ($form->get('utilisateurs')->getData() ?? [] as $u) {
                $apres[$u->getId()] = $u;
            }
            $ajouts = array_diff_key($apres, $avant);
            $retraits = array_diff_key($avant, $apres);
            foreach ($ajouts as $u) {
                $attribution->attribuer($ressource, $u);
                $logger->logf('Attribution', $module, '%s : Utilisateur : %s', $libelle, $u->getLogin());
            }
            foreach ($retraits as $u) {
                $attribution->retirer($ressource, $u);
                $logger->logf('Suppression', $module, '%s : Utilisateur retiré : %s', $libelle, $u->getLogin());
            }
            $this->managerRegistry->getManager()->flush();

            if ($ajouts || $retraits) {
                $this->addFlash('success', $this->t('%name% : %ajouts% utilisateur(s) ajouté(s), %retraits% retiré(s).', [
                    '%name%' => $libelle, '%ajouts%' => count($ajouts), '%retraits%' => count($retraits),
                ]));
            } else {
                $this->addFlash('info', $this->t('Aucun changement d\'attribution.'));
            }

            return $this->redirectToRoute($route, ['id' => $ressource->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render($template, [
            'ressource' => $ressource,
            'form' => $form->createView(),
            'attribution' => $attribution->pour($ressource),
        ]);
    }
}
