<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * Repère une session expirée : un témoin « connecté » (sans valeur sensible, valable jusqu'à la fermeture du
 * navigateur) est posé à la connexion et retiré à la déconnexion. Si une page protégée est demandée sans session
 * alors que le témoin est encore là, c'est que la session a expiré (voir CerebroAuthenticator::start).
 * EN: detects an expired session: a "logged in" marker cookie (no sensitive value, browser-session lifetime) is set at
 *     login and removed at logout. A protected page requested without a session while the marker is still there
 *     means the session expired (see CerebroAuthenticator::start).
 */
class SessionExpireeSubscriber implements EventSubscriberInterface
{
    public const TEMOIN = 'cerebro_connecte';

    public static function getSubscribedEvents(): array
    {
        return [
            LoginSuccessEvent::class => 'connexion',
            LogoutEvent::class => 'deconnexion',
        ];
    }

    public function connexion(LoginSuccessEvent $event): void
    {
        $event->getResponse()?->headers->setCookie(
            Cookie::create(self::TEMOIN, '1', 0, '/', null, $event->getRequest()->isSecure(), true, false, Cookie::SAMESITE_LAX)
        );
    }

    public function deconnexion(LogoutEvent $event): void
    {
        if ($reponse = $event->getResponse()) {
            self::retirer($event->getRequest(), $reponse);
        }
    }

    public static function retirer(Request $request, Response $reponse): void
    {
        $reponse->headers->clearCookie(self::TEMOIN, '/', null, $request->isSecure(), true, Cookie::SAMESITE_LAX);
    }
}
