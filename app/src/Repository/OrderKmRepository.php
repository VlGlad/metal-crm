<?php

namespace App\Repository;

use App\Entity\OrderKm;
use App\Entity\ProductionOrder;
use App\Entity\ProductionOrderFile;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<OrderKm>
 */
final class OrderKmRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OrderKm::class);
    }

    /** @return list<OrderKm> */
    public function findByOrder(ProductionOrder $order): array
    {
        return $this->findBy(['productionOrder' => $order], ['id' => 'ASC']);
    }

    public function findOneByIdAndOrder(int $id, ProductionOrder $order): ?OrderKm
    {
        return $this->findOneBy(['id' => $id, 'productionOrder' => $order]);
    }

    public function findOneByGeneratedFile(ProductionOrderFile $file): ?OrderKm
    {
        return $this->findOneBy(['generatedFile' => $file]);
    }

    public function hasDuplicateTitle(ProductionOrder $order, string $title, ?int $excludeKmId = null): bool
    {
        $qb = $this->createQueryBuilder('km')
            ->select('COUNT(km.id)')
            ->andWhere('km.productionOrder = :order')
            ->andWhere('LOWER(km.title) = :title')
            ->setParameter('order', $order)
            ->setParameter('title', mb_strtolower(trim($title)));

        if ($excludeKmId !== null) {
            $qb->andWhere('km.id != :excludeId')
                ->setParameter('excludeId', $excludeKmId);
        }

        return (int) $qb->getQuery()->getSingleScalarResult() > 0;
    }
}
