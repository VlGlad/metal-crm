<?php

namespace App\Controller\ProductionOrder;

use App\Entity\AuditLog;
use App\Entity\User;
use App\Repository\AuditLogRepository;
use App\Repository\OrderKmRepository;
use App\Repository\ProductionOrderRepository;
use App\Security\ProductionOrderAccess;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class GetOrderKmChangesController extends AbstractController
{
    public function __construct(
        private readonly ProductionOrderRepository $orders,
        private readonly OrderKmRepository $orderKms,
        private readonly AuditLogRepository $auditLogs,
        private readonly ProductionOrderAccess $access,
    ) {
    }

    #[Route('/api/orders/{id}/kms/{kmId}/changes', requirements: ['id' => '\d+', 'kmId' => '\d+'], methods: ['GET'])]
    public function __invoke(int $id, int $kmId): JsonResponse
    {
        $order = $this->orders->find($id);
        if ($order === null) {
            return $this->json(['message' => 'Заказ не найден.'], 404);
        }

        $user = $this->getUser();
        $user = $user instanceof User ? $user : null;

        if (!$this->access->canViewKm($user)) {
            return $this->json(['message' => 'Нет доступа к истории КМ.'], 403);
        }

        if ($this->orderKms->findOneByIdAndOrder($kmId, $order) === null) {
            return $this->json(['message' => 'КМ не найден.'], 404);
        }

        $logs = $this->auditLogs->findOrderKmChanges($id, $kmId);

        return $this->json([
            'changes' => array_map(
                static fn (AuditLog $log) => [
                    'id' => $log->getId(),
                    'action' => $log->getAction(),
                    'kmTitle' => $log->getContext()['kmTitle'] ?? null,
                    'actor' => $log->getUser()?->getFullName(),
                    'createdAt' => $log->getCreatedAt()->format(DATE_ATOM),
                    'summary' => $log->getContext()['summary'] ?? ['added' => 0, 'updated' => 0, 'removed' => 0, 'titleChanged' => false],
                ],
                $logs
            ),
        ]);
    }
}
