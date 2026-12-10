<?php

namespace App\Service;

use App\Entity\Utilisateurs;
use Doctrine\ORM\EntityManagerInterface;

class IpManuelleService
{
    private const CHAMPS_IP = [
        'vpn'    => 'IP_OVPN',
        'wg_pc'  => 'IP_WGPC',
        'wg_gsm' => 'IP_WGGSM',
    ];

    /**
     * @var EntityManagerInterface
     */
    private $em;

    public function __construct(EntityManagerInterface $em)
    {
        $this->em = $em;
    }

    public function champIpPour(string $type): string
    {
        if (!isset(self::CHAMPS_IP[$type])) {
            throw new \InvalidArgumentException("Type de connexion inconnu : $type");
        }

        return self::CHAMPS_IP[$type];
    }

    public function trouverConflitIp(string $type, string $ip, int $utilisateurIdExclu): ?Utilisateurs
    {
        $champ = $this->champIpPour($type);
        $repo = $this->em->getRepository(Utilisateurs::class);

        $existant = $repo->findOneBy([$champ => $ip]);

        if ($existant !== null && $existant->getId() !== $utilisateurIdExclu) {
            return $existant;
        }

        return null;
    }

    public function attribuerIp(string $type, Utilisateurs $utilisateur, string $ip): void
    {
        switch ($type) {
            case 'vpn':
                $utilisateur->setIPOVPN($ip);
                break;
            case 'wg_pc':
                $utilisateur->setIPWGPC($ip);
                break;
            case 'wg_gsm':
                $utilisateur->setIPWGGSM($ip);
                break;
            default:
                throw new \InvalidArgumentException("Type de connexion inconnu : $type");
        }
    }
}