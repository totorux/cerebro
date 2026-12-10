<?php

namespace App\Repository;

use App\Entity\Compte;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Compte>
 */
class CompteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Compte::class);
    }

    /** Recherche insensible à la casse (les identifiants sont enregistrés en minuscules). */
    public function findOneByIdentifiant(string $identifiant): ?Compte
    {
        return $this->findOneBy(['identifiant' => mb_strtolower(trim($identifiant))]);
    }

    public function compterSuperAdminsActifs(): int
    {
        return (int) $this->count(['superAdmin' => true, 'actif' => true]);
    }

    /** @return Compte[] */
    public function findTousTries(): array
    {
        return $this->createQueryBuilder('c')
            ->leftJoin('c.groupes', 'g')->addSelect('g')
            ->orderBy('c.identifiant', 'ASC')
            ->getQuery()->getResult();
    }
}
