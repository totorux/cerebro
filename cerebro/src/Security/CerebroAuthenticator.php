<?php

namespace App\Security;

use App\Entity\Compte;
use App\Repository\CompteRepository;
use App\EventSubscriber\SessionExpireeSubscriber;
use App\Repository\GroupeAccesRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Http\Authenticator\AbstractLoginFormAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\CsrfTokenBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\CustomCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\SecurityRequestAttributes;
use Symfony\Component\Security\Http\Util\TargetPathTrait;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Connexion à Cerebro selon CEREBRO_AUTH_MODE :
 *   ldap  : comptes de l'annuaire uniquement (comportement historique) ;
 *   local : comptes locaux de Cerebro uniquement ;
 *   mixte : compte local s'il existe, sinon annuaire.
 *
 * Un compte AD est créé dans Cerebro à sa première connexion, dans les groupes marqués
 * « groupe par défaut des nouveaux comptes AD » (aucun droit s'il n'y en a pas).
 */
class CerebroAuthenticator extends AbstractLoginFormAuthenticator
{
    use TargetPathTrait;

    public const MODES = ['ldap', 'local', 'mixte'];

    private readonly string $mode;

    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly CompteRepository $comptes,
        private readonly GroupeAccesRepository $groupes,
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly AnnuaireAd $annuaire,
        private readonly TranslatorInterface $traducteur,
        #[Autowire('%cerebro.auth_mode%')] string $mode,
    ) {
        $mode = strtolower(trim($mode)) ?: 'ldap';
        if (!in_array($mode, self::MODES, true)) {
            throw new \InvalidArgumentException(sprintf('CEREBRO_AUTH_MODE doit valoir ldap, local ou mixte (valeur : %s)', $mode));
        }
        $this->mode = $mode;
    }

    public function authenticate(Request $request): Passport
    {
        $identifiant = trim((string) $request->request->get('_username', ''));
        $motDePasse = (string) $request->request->get('_password', '');
        $request->getSession()->set(SecurityRequestAttributes::LAST_USERNAME, $identifiant);

        $badge = new UserBadge($identifiant, function (string $identifiant): Compte {
            $compte = $this->comptes->findOneByIdentifiant($identifiant);
            if ($compte !== null && $compte->isLocal()) {
                if ($this->mode === 'ldap') {
                    throw new UserNotFoundException(); // comptes locaux refusés en mode ldap
                }

                return $compte;
            }
            if ($this->mode === 'local') {
                // Compte AD existant ou identifiant inconnu : refusé de la même façon
                throw new UserNotFoundException();
            }
            if ($compte === null) {
                // Pas encore de compte Cerebro : créé après vérification dans l'annuaire
                $compte = (new Compte())->setIdentifiant($identifiant)->setSource(Compte::SOURCE_AD);
            }

            return $compte;
        });

        $credentials = new CustomCredentials(function (string $motDePasse, Compte $compte): bool {
            if ($compte->isLocal()) {
                $valide = $compte->getPassword() !== null && $motDePasse !== '' && $this->hasher->isPasswordValid($compte, $motDePasse);
                // Compte désactivé signalé seulement avec le bon mot de passe (ne révèle pas les comptes existants)
                if ($valide && !$compte->isActif()) {
                    throw new CustomUserMessageAccountStatusException('Ce compte est désactivé.');
                }

                return $valide;
            }
            // Compte AD : mot de passe vérifié dans l'annuaire (exception si injoignable)
            $resultat = $this->annuaire->verifier($compte->getIdentifiant(), $motDePasse);
            if ($resultat === null) {
                return false;
            }
            if (!$compte->isActif()) {
                throw new CustomUserMessageAccountStatusException('Ce compte est désactivé.');
            }
            if ($resultat['nom']) {
                $compte->setNom($resultat['nom']);
            }
            if ($compte->getId() === null) {
                foreach ($this->groupes->findDefautAd() as $groupe) {
                    $compte->addGroupe($groupe);
                }
                $this->em->persist($compte);
            }

            return true;
        }, $motDePasse);

        return new Passport($badge, $credentials, [
            new CsrfTokenBadge('authenticate', (string) $request->request->get('_csrf_token')),
        ]);
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        $compte = $token->getUser();
        if ($compte instanceof Compte) {
            $compte->setDerniereConnexion(new \DateTimeImmutable());
            $this->em->flush();
        }

        if ($cible = $this->getTargetPath($request->getSession(), $firewallName)) {
            return new RedirectResponse($cible);
        }

        return new RedirectResponse($this->urlGenerator->generate('accueil'));
    }

    /**
     * Page protégée demandée sans être connecté. Si le témoin de connexion est encore là, la session a expiré :
     * message sur la page de connexion (ou réponse JSON 401 pour les appels en arrière-plan), puis retour à la page
     * demandée après reconnexion (pages en GET).
     * EN: protected page requested while not logged in. With the login marker still present the session expired:
     *     message on the login page (or a 401 JSON answer for background calls), back to the page after login.
     */
    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        $expiree = $request->cookies->has(SessionExpireeSubscriber::TEMOIN);
        $message = $expiree
            ? $this->traducteur->trans('Votre session a expiré. Reconnectez-vous pour continuer.')
            : $this->traducteur->trans('Connexion requise.');

        if ($request->isXmlHttpRequest() || str_contains((string) $request->headers->get('Accept'), 'application/json')) {
            $reponse = new JsonResponse([
                'status' => 'erreur',
                'erreur' => $expiree ? 'session_expiree' : 'connexion_requise',
                'message' => $message,
                'login' => $this->getLoginUrl($request),
            ], Response::HTTP_UNAUTHORIZED);
        } else {
            if ($expiree && $request->hasSession()) {
                // « post » : le formulaire envoyé n'a pas été enregistré / the submitted form was not saved
                $request->getSession()->getFlashBag()->set('session_expiree', [$request->isMethodSafe() ? 'get' : 'post']);
            }
            $reponse = new RedirectResponse($this->getLoginUrl($request));
        }
        if ($expiree) {
            // Message affiché une seule fois / message shown once
            SessionExpireeSubscriber::retirer($request, $reponse);
        }

        return $reponse;
    }

    protected function getLoginUrl(Request $request): string
    {
        return $this->urlGenerator->generate('login');
    }

    public function getMode(): string
    {
        return $this->mode;
    }
}
