<?php

namespace App\Repository;

use App\Entity\ImprimantesPilotes;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @method ImprimantesPilotes|null find($id, $lockMode = null, $lockVersion = null)
 * @method ImprimantesPilotes|null findOneBy(array $criteria, array $orderBy = null)
 * @method ImprimantesPilotes[]    findAll()
 * @method ImprimantesPilotes[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 * @extends \Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository<\App\Entity\ImprimantesPilotes>
 */
class ImprimantesPilotesRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ImprimantesPilotes::class);
    }

    // /**
    //  * @return ImprimantesPilotes[] Returns an array of ImprimantesPilotes objects
    //  */
    /*
    public function findByExampleField($value)
    {
        return $this->createQueryBuilder('i')
            ->andWhere('i.exampleField = :val')
            ->setParameter('val', $value)
            ->orderBy('i.id', 'ASC')
            ->setMaxResults(10)
            ->getQuery()
            ->getResult()
        ;
    }
    */

    /*
    public function findOneBySomeField($value): ?ImprimantesPilotes
    {
        return $this->createQueryBuilder('i')
            ->andWhere('i.exampleField = :val')
            ->setParameter('val', $value)
            ->getQuery()
            ->getOneOrNullResult()
        ;
    }
    */
}
