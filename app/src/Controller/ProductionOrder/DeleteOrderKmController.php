<?php

namespace App\Controller\ProductionOrder;

use App\Entity\User;
use App\Repository\OrderKmRepository;
use App\Repository\ProductionOrderRepository;
use App\Security\ProductionOrderAccess;
use App\Service\OrderKmAuditRecorder;
use App\Service\OrderKmDiffBuilder;
use App\Service\OrderKmSerializer;
use App\Service\ProductionOrderApprovalStatus;
use App\Service\ProductionOrderFileStorage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class DeleteOrderKmController extends AbstractController
{
    public function __construct(
        private readonly ProductionOrderRepository $orders,
        private readonly OrderKmRepository $orderKms,
        private readonly EntityManagerInterface $entityManager,
        private readonly ProductionOrderAccess $access,
        private readonly ProductionOrderFileStorage $storage,
        private readonly ProductionOrderApprovalStatus $approvalStatus,
        private readonly OrderKmDiffBuilder $diffBuilder,
        private readonly OrderKmAuditRecorder $auditRecorder,
        private readonly OrderKmSerializer $serializer,
    ) {
    }

    #[Route('/api/orders/{id}/kms/{kmId}', requirements: ['id' => '\d+', 'kmId' => '\d+'], methods: ['DELETE'])]
    public function __invoke(int $id, int $kmId): JsonResponse
    {
        $order = $this->orders->find($id);
        if (!$order) {
            return $this->json(['message' => 'Заказ не найден.'], 404);
        }

        $user = $this->getUser();
        $user = $user instanceof User ? $user : null;

        if (!$this->access->canManageKm($user)) {
            return $this->json(['message' => 'Нет права удалять КМ.'], 403);
        }

        $km = $this->orderKms->findOneByIdAndOrder($kmId, $order);
        if (!$km) {
            return $this->json(['message' => 'КМ не найден.'], 404);
        }

        $eligibility = $this->serializer->deleteEligibility($km, $user);
        if (!$eligibility['canDelete']) {
            return $this->json([
                'message' => $eligibility['reason'] ?? 'Нельзя удалить КМ.',
            ], 422);
        }

        $beforeSnapshots = $this->diffBuilder->snapshotItems($km->getItems());
        $diff = $this->diffBuilder->build($beforeSnapshots, []);

        $file = $km->getGeneratedFile();
        $workflow = $this->serializer->workflowForKm($km);
        $storedName = $file?->getStoredName();

        $this->auditRecorder->record('delete', $order, $km, $user, $diff);

        $km->setGeneratedFile(null);
        if ($workflow) {
            $this->entityManager->remove($workflow);
        }
        if ($file) {
            $this->entityManager->remove($file);
            $order->removeFile($file)->touch();
        }

        $this->entityManager->remove($km);
        $this->approvalStatus->recalculate($order);
        $this->entityManager->flush();

        if ($storedName !== null) {
            $this->storage->delete($storedName);
        }

        return $this->json([
            'deleted' => true,
            'remainingKms' => $this->serializer->serializeKmTabs($order),
        ]);
    }
}
