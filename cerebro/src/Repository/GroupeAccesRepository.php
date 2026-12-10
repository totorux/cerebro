<?php

namespace App\Repository;

use App\Entity\GroupeAcces;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<GroupeAcces>
 */
class GroupeAccesRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GroupeAcces::class);
    }

    /** Groupes attribués automatiquement aux comptes AD créés à leur première connexion. @return GroupeAcces[] */
    public function findDefautAd(): array
    {
        return $this->findBy(['defautAd' => true], ['nom' => 'ASC']);
    }

    /** @return GroupeAcces[] */
    public function findTousTries(): array
    {
        return $this->createQueryBuilder('g')
            ->leftJoin('g.comptes', 'c')->addSelect('c')
            ->orderBy('g.nom', 'ASC')
            ->getQuery()->getResult();
    }
}
