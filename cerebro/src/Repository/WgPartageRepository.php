<?php

namespace App\Repository;

use App\Entity\Vpn;
use App\Entity\WgPartage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<WgPartage>
 */
class WgPartageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WgPartage::class);
    }

    public function findOneByToken(string $token): ?WgPartage
    {
        return $this->findOneBy(['tokenHash' => WgPartage::hasherToken($token)]);
    }

    /**
     * Révoque tous les liens encore actifs d'un VPN pour un type donné.
     * Garantit qu'un seul lien valide existe à un instant T.
     */
    public function revoquerActifs(Vpn $vpn, string $type, \DateTimeImmutable $maintenant): int
    {
        return $this->createQueryBuilder('p')
            ->update()
            ->set('p.dateRevocation', ':maintenant')
            ->where('p.vpn = :vpn')
            ->andWhere('p.type = :type')
            ->andWhere('p.dateUtilisation IS NULL')
            ->andWhere('p.dateRevocation IS NULL')
            ->setParameter('maintenant', $maintenant)
            ->setParameter('vpn', $vpn)
            ->setParameter('type', $type)
            ->getQuery()
            ->execute();
    }

    /**
     * Consommation atomique : un seul UPDATE conditionnel.
     * Si deux requêtes arrivent en même temps, une seule obtient 1 ligne modifiée.
     */
    public function consommer(WgPartage $partage, \DateTimeImmutable $maintenant, ?string $ip): bool
    {
        $nb = $this->createQueryBuilder('p')
            ->update()
            ->set('p.dateUtilisation', ':maintenant')
            ->set('p.ipUtilisation', ':ip')
            ->where('p.id = :id')
            ->andWhere('p.dateUtilisation IS NULL')
            ->andWhere('p.dateRevocation IS NULL')
            ->setParameter('maintenant', $maintenant)
            ->setParameter('ip', $ip)
            ->setParameter('id', $partage->getId())
            ->getQuery()
            ->execute();

        return $nb === 1;
    }

    public function findDernier(Vpn $vpn, string $type): ?WgPartage
    {
        return $this->findOneBy(['vpn' => $vpn, 'type' => $type], ['dateCreation' => 'DESC']);
    }
}
