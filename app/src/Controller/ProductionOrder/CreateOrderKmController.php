<?php

namespace App\Controller\ProductionOrder;

use App\Entity\User;
use App\Repository\ProductionOrderRepository;
use App\Security\ProductionOrderAccess;
use App\Service\OrderKmSaver;
use App\Service\OrderKmSerializer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class CreateOrderKmController extends AbstractController
{
    public function __construct(
        private readonly ProductionOrderRepository $orders,
        private readonly ProductionOrderAccess $access,
        private readonly OrderKmSaver $saver,
        private readonly OrderKmSerializer $serializer,
    ) {
    }

    #[Route('/api/orders/{id}/kms', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function __invoke(int $id, Request $request): JsonResponse
    {
        $order = $this->orders->find($id);
        if (!$order) {
            return $this->json(['message' => 'Заказ не найден.'], 404);
        }

        $user = $this->getUser();
        $user = $user instanceof User ? $user : null;

        if (!$this->access->canManageKm($user)) {
            return $this->json(['message' => 'Нет права формировать или редактировать КМ.'], 403);
        }

        $data = $this->decodeJson($request);
        $rawItems = $data['items'] ?? null;

        if (!is_array($rawItems) || count($rawItems) === 0) {
            return $this->json(['message' => 'Добавьте хотя бы одну строку КМ.'], 422);
        }

        $rawTitle = is_scalar($data['title'] ?? null) ? (string) $data['title'] : '';
        $result = $this->saver->save($order, null, $rawTitle, $rawItems, $user);

        if (isset($result['error'])) {
            return $this->json(['message' => $result['error']], $result['status']);
        }

        return $this->json(
            $this->serializer->serialize($order, $result['km'], $user, $result['approvalReset']),
            201
        );
    }

    private function decodeJson(Request $request): array
    {
        try {
            $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return [];
        }

        return is_array($data) ? $data : [];
    }
}
