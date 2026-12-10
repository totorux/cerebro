<?php

namespace App\Repository;

use Doctrine\ORM\Exception\ORMException;
use App\Entity\Debsmultirem;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\OptimisticLockException;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Debsmultirem>
 *
 * @method Debsmultirem|null find($id, $lockMode = null, $lockVersion = null)
 * @method Debsmultirem|null findOneBy(array $criteria, array $orderBy = null)
 * @method Debsmultirem[]    findAll()
 * @method Debsmultirem[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class DebsmultiremRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Debsmultirem::class);
    }

    /**
     * @throws ORMException
     * @throws OptimisticLockException
     */
    public function add(Debsmultirem $entity, bool $flush = true): void
    {
        $this->getEntityManager()->persist($entity);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @throws ORMException
     * @throws OptimisticLockException
     */
    public function remove(Debsmultirem $entity, bool $flush = true): void
    {
        $this->getEntityManager()->remove($entity);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    // /**
    //  * @return Debsmultirem[] Returns an array of Debsmultirem objects
    //  */
    /*
    public function findByExampleField($value)
    {
        return $this->createQueryBuilder('d')
            ->andWhere('d.exampleField = :val')
            ->setParameter('val', $value)
            ->orderBy('d.id', 'ASC')
            ->setMaxResults(10)
            ->getQuery()
            ->getResult()
        ;
    }
    */

    /*
    public function findOneBySomeField($value): ?Debsmultirem
    {
        return $this->createQueryBuilder('d')
            ->andWhere('d.exampleField = :val')
            ->setParameter('val', $value)
            ->getQuery()
            ->getOneOrNullResult()
        ;
    }
    */
}
