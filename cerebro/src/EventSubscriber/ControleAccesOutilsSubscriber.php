<?php

namespace App\EventSubscriber;

use App\Security\Outils;
use App\Security\OutilVoter;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Contrôle d'accès de chaque page rattachée à un outil (App\Security\Outils) :
 * consultation pour l'affichage, modification pour les formulaires et toute requête
 * autre que GET. Refus = page « accès refusé » (403).
 *
 * Les pages publiques (/login, /visu, /ovpn…) ne sont rattachées à aucun outil ;
 * la connexion elle-même est exigée par access_control (security.yaml).
 */
class ControleAccesOutilsSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly Security $security)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::CONTROLLER => 'controler'];
    }

    public function controler(ControllerEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        $outil = Outils::pourChemin($request->getPathInfo());
        if ($outil === null || $this->security->getUser() === null) {
            return;
        }

        $modification = Outils::modificationRequise($request);
        $attribut = $modification ? OutilVoter::MODIFICATION : OutilVoter::LECTURE;
        if (!$this->security->isGranted($attribut, $outil)) {
            $exception = new AccessDeniedException(sprintf(
                '%s : droit de %s requis.',
                Outils::libelle($outil),
                $modification ? 'modification' : 'consultation'
            ));
            $exception->setAttributes([$attribut]);
            $exception->setSubject($outil);

            throw $exception;
        }
    }
}
