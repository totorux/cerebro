<?php

namespace App\EventSubscriber;

use App\Entity\Compte;
use App\Service\Langues;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * Langue de chaque page : celle du compte connecté, sinon celle choisie sur la page de
 * connexion (session), sinon la langue par défaut (CEREBRO_LOCALE).
 *
 * Après le pare-feu (priorité 8), pour connaître l'utilisateur. LocaleSwitcher change la
 * langue de la requête, du traducteur et des services qui en dépendent.
 */
class LangueSubscriber implements EventSubscriberInterface
{
    public const SESSION = 'cerebro_langue';

    public function __construct(
        private readonly Langues $langues,
        private readonly Security $security,
        private readonly LocaleSwitcher $localeSwitcher,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['appliquer', 7]];
    }

    public function appliquer(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        $compte = $this->security->getUser();
        $langue = $compte instanceof Compte ? $this->langues->normaliser($compte->getLangue()) : null;
        if ($langue === null && $request->hasPreviousSession()) {
            $langue = $this->langues->normaliser($request->getSession()->get(self::SESSION));
        }
        $langue ??= $this->langues->getDefaut();
        $request->setLocale($langue);               // app.request.locale, <html lang>
        $this->localeSwitcher->setLocale($langue);  // traducteur et services dépendant de la langue
    }
}
