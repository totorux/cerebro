<?php

namespace App\Repository;

use App\Entity\ImprimantesModeles;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @method ImprimantesModeles|null find($id, $lockMode = null, $lockVersion = null)
 * @method ImprimantesModeles|null findOneBy(array $criteria, array $orderBy = null)
 * @method ImprimantesModeles[]    findAll()
 * @method ImprimantesModeles[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 * @extends \Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository<\App\Entity\ImprimantesModeles>
 */
class ImprimantesModelesRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ImprimantesModeles::class);
    }

    // /**
    //  * @return ImprimantesModeles[] Returns an array of ImprimantesModeles objects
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
    public function findOneBySomeField($value): ?ImprimantesModeles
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
