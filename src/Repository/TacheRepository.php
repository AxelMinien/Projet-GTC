<?php

namespace App\Repository;

use App\Entity\Tache;
use App\Entity\Utilisateur;
use App\Enum\Statut;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class TacheRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Tache::class);
    }

    public function findAffecteesA(Utilisateur $user): array
    {
        return $this->createQueryBuilder('t')
            ->andWhere('t.affecteA = :user')
            ->setParameter('user', $user)
            ->orderBy('t.dateEcheance', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findEcheancesProches(\DateTime $limite, ?Utilisateur $user = null): array
    {
        $qb = $this->createQueryBuilder('t')
            ->andWhere('t.dateEcheance IS NOT NULL')
            ->andWhere('t.dateEcheance <= :limite')
            ->andWhere('t.statut != :termine')
            ->setParameter('limite', $limite)
            ->setParameter('termine', Statut::TERMINEE)
            ->orderBy('t.dateEcheance', 'ASC');

        if ($user !== null) {
            $qb->andWhere('t.affecteA = :user')
               ->setParameter('user', $user);
        }

        return $qb->getQuery()->getResult();
    }
}