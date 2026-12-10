<?php

namespace App\Repository;

use App\Entity\AuditLog;
use App\Enum\AuditEntityType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

final class AuditLogRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AuditLog::class);
    }

    /** @return list<AuditLog> */
    public function findOrderChanges(int $orderId, ?int $beforeId, int $limit): array
    {
        $query = $this->createQueryBuilder('audit')
            ->leftJoin('audit.user', 'actor')
            ->addSelect('actor')
            ->andWhere('(
                (audit.entityType = :orderType AND audit.entityId = :orderId)
                OR (audit.entityType IN (:childTypes) AND audit.parentEntityType = :orderType AND audit.parentEntityId = :orderId)
            )')
            ->setParameter('orderType', AuditEntityType::ProductionOrder->value)
            ->setParameter('childTypes', [
                AuditEntityType::ProductionOrderFile->value,
                AuditEntityType::OrderKm->value,
            ])
            ->setParameter('orderId', $orderId)
            ->orderBy('audit.id', 'DESC')
            ->setMaxResults($limit);

        if ($beforeId !== null) {
            $query->andWhere('audit.id < :beforeId')->setParameter('beforeId', $beforeId);
        }

        return $query->getQuery()->getResult();
    }

    /** @return list<AuditLog> */
    public function findOrderKmChanges(int $orderId, ?int $kmId = null, int $limit = 50): array
    {
        $qb = $this->createQueryBuilder('audit')
            ->leftJoin('audit.user', 'actor')
            ->addSelect('actor')
            ->andWhere('audit.entityType = :kmType')
            ->andWhere('audit.parentEntityType = :orderType')
            ->andWhere('audit.parentEntityId = :orderId')
            ->setParameter('kmType', AuditEntityType::OrderKm->value)
            ->setParameter('orderType', AuditEntityType::ProductionOrder->value)
            ->setParameter('orderId', $orderId)
            ->orderBy('audit.id', 'DESC')
            ->setMaxResults($limit);

        if ($kmId !== null) {
            $qb->andWhere('audit.entityId = :kmId')
                ->setParameter('kmId', $kmId);
        }

        return $qb->getQuery()->getResult();
    }

    public function findOrderKmChange(int $orderId, int $logId): ?AuditLog
    {
        return $this->createQueryBuilder('audit')
            ->leftJoin('audit.user', 'actor')
            ->addSelect('actor')
            ->andWhere('audit.id = :logId')
            ->andWhere('audit.entityType = :kmType')
            ->andWhere('audit.parentEntityType = :orderType')
            ->andWhere('audit.parentEntityId = :orderId')
            ->setParameter('logId', $logId)
            ->setParameter('kmType', AuditEntityType::OrderKm->value)
            ->setParameter('orderType', AuditEntityType::ProductionOrder->value)
            ->setParameter('orderId', $orderId)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
