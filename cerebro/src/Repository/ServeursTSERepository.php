<?php

namespace App\Repository;

use App\Entity\ServeursTSE;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @method ServeursTSE|null find($id, $lockMode = null, $lockVersion = null)
 * @method ServeursTSE|null findOneBy(array $criteria, array $orderBy = null)
 * @method ServeursTSE[]    findAll()
 * @method ServeursTSE[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 * @extends \Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository<\App\Entity\ServeursTSE>
 */
class ServeursTSERepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ServeursTSE::class);
    }

    public function MyfindByGroupe($value)
    {
      return $this->createQueryBuilder('serveurtse')
          ->Leftjoin('serveurtse.Groupe', 't')
          ->Where('t.id = :val')
          ->setParameter('val', $value)
          ->orderBy('serveurtse.id', 'ASC')
          ->getQuery()
          ->getArrayResult();
    }
    // /**
    //  * @return ServeursTSE[] Returns an array of ServeursTSE objects
    //  */
    /*
    public function findByExampleField($value)
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.exampleField = :val')
            ->setParameter('val', $value)
            ->orderBy('s.id', 'ASC')
            ->setMaxResults(10)
            ->getQuery()
            ->getResult()
        ;
    }
    */

    /*
    public function findOneBySomeField($value): ?ServeursTSE
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.exampleField = :val')
            ->setParameter('val', $value)
            ->getQuery()
            ->getOneOrNullResult()
        ;
    }
    */
}
