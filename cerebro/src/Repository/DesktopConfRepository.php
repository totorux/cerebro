<?php

namespace App\Repository;

use Doctrine\ORM\Exception\ORMException;
use App\Entity\DesktopConf;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\OptimisticLockException;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DesktopConf>
 *
 * @method DesktopConf|null find($id, $lockMode = null, $lockVersion = null)
 * @method DesktopConf|null findOneBy(array $criteria, array $orderBy = null)
 * @method DesktopConf[]    findAll()
 * @method DesktopConf[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class DesktopConfRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DesktopConf::class);
    }

    /**
     * @throws ORMException
     * @throws OptimisticLockException
     */
    public function add(DesktopConf $entity, bool $flush = true): void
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
    public function remove(DesktopConf $entity, bool $flush = true): void
    {
        $this->getEntityManager()->remove($entity);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function MyfindByServices($value)
    {
      return $this->createQueryBuilder('desktopconf')
          ->Leftjoin('desktopconf.Groupe', 't')
          ->Where('t.id = :val')
          ->setParameter('val', $value)
          ->orderBy('desktopconf.id', 'ASC')
          ->getQuery()
          ->getArrayResult();
    }

    // /**
    //  * @return DesktopConf[] Returns an array of DesktopConf objects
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
    public function findOneBySomeField($value): ?DesktopConf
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
