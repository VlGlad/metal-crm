<?php

namespace App\Controller\ProductionOrder;

use App\Entity\User;
use App\Repository\OrderKmRepository;
use App\Repository\ProductionOrderRepository;
use App\Security\ProductionOrderAccess;
use App\Service\OrderKmSaver;
use App\Service\OrderKmSerializer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class SaveOrderKmController extends AbstractController
{
    public function __construct(
        private readonly ProductionOrderRepository $orders,
        private readonly OrderKmRepository $orderKms,
        private readonly ProductionOrderAccess $access,
        private readonly OrderKmSaver $saver,
        private readonly OrderKmSerializer $serializer,
    ) {
    }

    #[Route('/api/orders/{id}/kms/{kmId}', requirements: ['id' => '\d+', 'kmId' => '\d+'], methods: ['PUT'])]
    public function __invoke(int $id, int $kmId, Request $request): JsonResponse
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

        $km = $this->orderKms->findOneByIdAndOrder($kmId, $order);
        if (!$km) {
            return $this->json(['message' => 'КМ не найден.'], 404);
        }

        $data = $this->decodeJson($request);
        $rawItems = $data['items'] ?? null;

        if (!is_array($rawItems) || count($rawItems) === 0) {
            return $this->json(['message' => 'Добавьте хотя бы одну строку КМ (для удаления используйте кнопку «Удалить КМ»).'], 422);
        }

        $rawTitle = is_scalar($data['title'] ?? null) ? (string) $data['title'] : $km->getTitle();
        $result = $this->saver->save($order, $km, $rawTitle, $rawItems, $user);

        if (isset($result['error'])) {
            return $this->json(['message' => $result['error']], $result['status']);
        }

        $payload = $this->serializer->serialize($order, $result['km'], $user, $result['approvalReset']);

        if ($result['unchanged']) {
            $payload['unchanged'] = true;
        }

        return $this->json($payload);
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
