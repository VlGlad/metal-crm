<?php

namespace App\Controller\ProductionOrder;

use App\Entity\User;
use App\Repository\OrderKmRepository;
use App\Repository\ProductionOrderRepository;
use App\Security\ProductionOrderAccess;
use App\Service\OrderKmSerializer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class GetOrderKmController extends AbstractController
{
    public function __construct(
        private readonly ProductionOrderRepository $orders,
        private readonly OrderKmRepository $orderKms,
        private readonly ProductionOrderAccess $access,
        private readonly OrderKmSerializer $serializer,
    ) {
    }

    #[Route('/api/orders/{id}/kms/{kmId}', requirements: ['id' => '\d+', 'kmId' => '\d+'], methods: ['GET'])]
    public function __invoke(int $id, int $kmId): JsonResponse
    {
        $order = $this->orders->find($id);
        if (!$order) {
            return $this->json(['message' => 'Заказ не найден.'], 404);
        }

        $user = $this->getUser();
        $user = $user instanceof User ? $user : null;

        if (!$this->access->canViewKm($user)) {
            return $this->json(['message' => 'Нет доступа к КМ заказа.'], 403);
        }

        $km = $this->orderKms->findOneByIdAndOrder($kmId, $order);
        if (!$km) {
            return $this->json(['message' => 'КМ не найден.'], 404);
        }

        return $this->json($this->serializer->serialize($order, $km, $user));
    }
}
