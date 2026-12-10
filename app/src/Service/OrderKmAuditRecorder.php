<?php

namespace App\Service;

use App\Entity\AuditLog;
use App\Entity\OrderKm;
use App\Entity\ProductionOrder;
use App\Entity\User;
use App\Enum\AuditEntityType;
use Doctrine\ORM\EntityManagerInterface;

final class OrderKmAuditRecorder
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param array{
     *     titleChange?: ?array{oldValue: string, newValue: string},
     *     summary: array{added: int, updated: int, removed: int, titleChanged?: bool},
     *     added: list<array<string, mixed>>,
     *     updated: list<array<string, mixed>>,
     *     removed: list<array<string, mixed>>
     * } $diff
     */
    public function record(
        string $action,
        ProductionOrder $order,
        ?OrderKm $km,
        ?User $actor,
        array $diff,
    ): AuditLog {
        $log = (new AuditLog($action, AuditEntityType::OrderKm, $km?->getId()))
            ->setUser($actor)
            ->setParentEntityType(AuditEntityType::ProductionOrder)
            ->setParentEntityId($order->getId())
            ->setContext([
                'kmTitle' => $km?->getTitle(),
                'titleChange' => $diff['titleChange'] ?? null,
                'summary' => $diff['summary'],
                'added' => $diff['added'],
                'updated' => $diff['updated'],
                'removed' => $diff['removed'],
            ]);

        $this->entityManager->persist($log);

        return $log;
    }
}
