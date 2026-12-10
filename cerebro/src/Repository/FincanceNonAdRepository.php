<?php

namespace App\Repository;

use App\Entity\FincanceNonAd;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @method FincanceNonAd|null find($id, $lockMode = null, $lockVersion = null)
 * @method FincanceNonAd|null findOneBy(array $criteria, array $orderBy = null)
 * @method FincanceNonAd[]    findAll()
 * @method FincanceNonAd[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 * @extends \Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository<\App\Entity\FincanceNonAd>
 */
class FincanceNonAdRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FincanceNonAd::class);
    }

    // /**
    //  * @return FincanceNonAd[] Returns an array of FincanceNonAd objects
    //  */
    /*
    public function findByExampleField($value)
    {
        return $this->createQueryBuilder('f')
            ->andWhere('f.exampleField = :val')
            ->setParameter('val', $value)
            ->orderBy('f.id', 'ASC')
            ->setMaxResults(10)
            ->getQuery()
            ->getResult()
        ;
    }
    */

    /*
    public function findOneBySomeField($value): ?FincanceNonAd
    {
        return $this->createQueryBuilder('f')
            ->andWhere('f.exampleField = :val')
            ->setParameter('val', $value)
            ->getQuery()
            ->getOneOrNullResult()
        ;
    }
    */
}
