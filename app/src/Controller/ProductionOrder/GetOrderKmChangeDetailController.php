<?php

namespace App\Controller\ProductionOrder;

use App\Entity\User;
use App\Repository\AuditLogRepository;
use App\Repository\ProductionOrderRepository;
use App\Security\ProductionOrderAccess;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class GetOrderKmChangeDetailController extends AbstractController
{
    public function __construct(
        private readonly ProductionOrderRepository $orders,
        private readonly AuditLogRepository $auditLogs,
        private readonly ProductionOrderAccess $access,
    ) {
    }

    #[Route('/api/orders/{id}/km/changes/{logId}', requirements: ['id' => '\d+', 'logId' => '\d+'], methods: ['GET'])]
    public function __invoke(int $id, int $logId): JsonResponse
    {
        if ($this->orders->find($id) === null) {
            return $this->json(['message' => 'Заказ не найден.'], 404);
        }

        $user = $this->getUser();
        $user = $user instanceof User ? $user : null;

        if (!$this->access->canViewKm($user)) {
            return $this->json(['message' => 'Нет доступа к истории КМ.'], 403);
        }

        $log = $this->auditLogs->findOrderKmChange($id, $logId);
        if (!$log) {
            return $this->json(['message' => 'Запись истории КМ не найдена.'], 404);
        }

        $context = $log->getContext() ?? [];

        return $this->json([
            'id' => $log->getId(),
            'action' => $log->getAction(),
            'kmTitle' => $context['kmTitle'] ?? null,
            'titleChange' => $context['titleChange'] ?? null,
            'actor' => $log->getUser()?->getFullName(),
            'createdAt' => $log->getCreatedAt()->format(DATE_ATOM),
            'summary' => $context['summary'] ?? ['added' => 0, 'updated' => 0, 'removed' => 0, 'titleChanged' => false],
            'added' => $context['added'] ?? [],
            'updated' => $context['updated'] ?? [],
            'removed' => $context['removed'] ?? [],
        ]);
    }
}
