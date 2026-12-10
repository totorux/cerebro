<?php

namespace App\Service;

use App\Entity\Vpn;
use App\Entity\WgPartage;
use App\Repository\WgPartageRepository;
use Doctrine\ORM\EntityManagerInterface;

class WgPartageService
{
    /** @var EntityManagerInterface */
    private $em;

    /** @var WgPartageRepository */
    private $repository;

    /** @var string Dossier où le script dépose wggsm_<login>.png */
    private $dossierFichiers;

    public function __construct(
        EntityManagerInterface $em,
        WgPartageRepository $repository,
        string $dossierFichiers
    ) {
        $this->em = $em;
        $this->repository = $repository;
        $this->dossierFichiers = rtrim($dossierFichiers, '/') . '/';
    }

    /**
     * Crée un nouveau lien à usage unique et révoque les précédents.
     * Retourne le jeton EN CLAIR : c'est la seule fois où il est connu.
     *
     * @return array{token: string, partage: WgPartage}
     */
    public function creer(Vpn $vpn, string $type, ?string $creePar): array
    {
        $login = $this->getLogin($vpn);
        if (!is_file($this->cheminFichier($type, $login))) {
            throw new \RuntimeException("Aucune configuration WireGuard générée pour cet utilisateur.");
        }

        $maintenant = new \DateTimeImmutable();
        $this->repository->revoquerActifs($vpn, $type, $maintenant);

        // 32 octets aléatoires -> 43 caractères base64url, non devinable
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        $partage = new WgPartage($vpn, $type, WgPartage::hasherToken($token), $maintenant, $creePar);

        $this->em->persist($partage);
        $this->em->flush();

        return ['token' => $token, 'partage' => $partage];
    }

    /**
     * Révoque les liens actifs (à appeler quand le tunnel est recréé/supprimé).
     */
    public function revoquer(Vpn $vpn, string $type): void
    {
        $this->repository->revoquerActifs($vpn, $type, new \DateTimeImmutable());
    }

    /**
     * Consomme le lien correspondant au jeton et renvoie le partage + le contenu du fichier,
     * ou null si le lien est inconnu, déjà consulté ou révoqué.
     *
     * @return array{partage: WgPartage, contenu: string}|null
     */
    public function consommer(string $token, ?string $ip): ?array
    {
        $partage = $this->repository->findOneByToken($token);
        if ($partage === null || !$partage->estUtilisable()) {
            return null;
        }

        // On lit le fichier AVANT de consommer : si le fichier a disparu,
        // le lien n'est pas brûlé pour rien.
        $chemin = $this->cheminFichier($partage->getType(), $this->getLogin($partage->getVpn()));
        $contenu = is_file($chemin) ? file_get_contents($chemin) : false;
        if ($contenu === false) {
            return null;
        }

        // UPDATE conditionnel atomique : en cas de double clic simultané, un seul passe
        if (!$this->repository->consommer($partage, new \DateTimeImmutable(), $ip)) {
            return null;
        }

        return ['partage' => $partage, 'contenu' => $contenu];
    }

    public function getDernier(Vpn $vpn, string $type): ?WgPartage
    {
        return $this->repository->findDernier($vpn, $type);
    }

    private function cheminFichier(string $type, string $login): string
    {
        // basename() empêche toute traversée de répertoire via le login
        return $this->dossierFichiers . basename($type . '_' . $login . '.png');
    }

    private function getLogin(Vpn $vpn): string
    {
        $utilisateur = $vpn->getIdUtilisateurs();
        if ($utilisateur === null) {
            throw new \RuntimeException('Utilisateur introuvable pour ce VPN.');
        }

        return $utilisateur->getLogin();
    }
}
