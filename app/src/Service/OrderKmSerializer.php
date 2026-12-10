<?php

namespace App\Service;

use App\Entity\DocumentWorkflow;
use App\Entity\OrderKm;
use App\Entity\OrderKmItem;
use App\Entity\ProductionOrder;
use App\Entity\TaskAssignment;
use App\Entity\User;
use App\Repository\OrderKmRepository;
use App\Security\ProductionOrderAccess;
use Doctrine\ORM\EntityManagerInterface;

final class OrderKmSerializer
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly OrderKmRepository $orderKms,
        private readonly OrderKmPdfGenerator $pdfGenerator,
        private readonly ProductionOrderAccess $access,
    ) {
    }

    public function workflowForKm(?OrderKm $km): ?DocumentWorkflow
    {
        $file = $km?->getGeneratedFile();
        if (!$file) {
            return null;
        }

        return $this->entityManager->getRepository(DocumentWorkflow::class)
            ->findOneBy(['productionOrderFile' => $file]);
    }

    public function suggestDefaultTitle(ProductionOrder $order): string
    {
        $base = $this->pdfGenerator->defaultBaseTitle($order);
        if (!$this->orderKms->hasDuplicateTitle($order, $base)) {
            return $base;
        }

        $suffix = 2;
        while ($this->orderKms->hasDuplicateTitle($order, sprintf('%s (%d)', $base, $suffix))) {
            $suffix++;
        }

        return sprintf('%s (%d)', $base, $suffix);
    }

    /**
     * @return list<array{id: ?int, title: string, workflowStatus: ?string, itemsCount: int}>
     */
    public function serializeKmTabs(ProductionOrder $order): array
    {
        return array_map(
            fn (OrderKm $km) => [
                'id' => $km->getId(),
                'title' => $km->getTitle(),
                'workflowStatus' => $this->workflowForKm($km)?->getStatus(),
                'itemsCount' => $km->getItems()->count(),
            ],
            $this->orderKms->findByOrder($order)
        );
    }

    public function serializeList(ProductionOrder $order, ?User $user): array
    {
        return [
            'order' => [
                'id' => $order->getId(),
                'number' => $order->getNumber(),
                'name' => $order->getName(),
                'status' => $order->getStatus()->value,
            ],
            'kms' => $this->serializeKmTabs($order),
            'defaultTitle' => $this->suggestDefaultTitle($order),
            'permissions' => [
                'canEdit' => $this->access->canManageKm($user),
            ],
        ];
    }

    /**
     * @return array{canDelete: bool, reason: ?string}
     */
    public function deleteEligibility(?OrderKm $km, ?User $user): array
    {
        if (!$km || !$this->access->canManageKm($user)) {
            return ['canDelete' => false, 'reason' => null];
        }

        $workflow = $this->workflowForKm($km);

        if ($workflow && $workflow->getStatus() !== DocumentWorkflow::STATUS_DRAFT) {
            return [
                'canDelete' => false,
                'reason' => 'КМ с запущенным или завершённым согласованием удалить нельзя.',
            ];
        }

        if ($workflow && $workflow->getFiles()->count() > 0) {
            return [
                'canDelete' => false,
                'reason' => 'Сначала удалите дополнительные файлы документа КМ в документообороте.',
            ];
        }

        if ($workflow && $this->entityManager->getRepository(TaskAssignment::class)->count(['documentWorkflow' => $workflow]) > 0) {
            return [
                'canDelete' => false,
                'reason' => 'КМ с созданными поручениями удалить нельзя.',
            ];
        }

        return ['canDelete' => true, 'reason' => null];
    }

    public function serialize(ProductionOrder $order, ?OrderKm $km, ?User $user, bool $approvalReset = false): array
    {
        $workflow = $this->workflowForKm($km);
        $file = $km?->getGeneratedFile();
        $deleteCheck = $this->deleteEligibility($km, $user);

        $items = [];
        if ($km) {
            foreach ($km->getItems() as $item) {
                $part = $item->getPart();
                $row = [
                    'id' => $item->getId(),
                    'partId' => $part?->getId(),
                    'partMarkPosition' => $part?->getMarkPosition() ?? '',
                    'partName' => $part?->getName() ?? '',
                    'partLabel' => $part ? OrderKmDiffBuilder::formatPartLabel($part) : OrderKmDiffBuilder::EMPTY_LABEL,
                ];

                foreach (array_keys(OrderKmItem::MANUAL_FIELDS) as $field) {
                    $row[$field] = $item->getFieldValue($field);
                }

                $items[] = $row;
            }
        }

        return [
            'exists' => $km !== null,
            'id' => $km?->getId(),
            'title' => $km ? $km->getTitle() : $this->suggestDefaultTitle($order),
            'defaultTitle' => $this->suggestDefaultTitle($order),
            'kms' => $this->serializeKmTabs($order),
            'order' => [
                'id' => $order->getId(),
                'number' => $order->getNumber(),
                'name' => $order->getName(),
                'status' => $order->getStatus()->value,
            ],
            'items' => $items,
            'file' => $file ? [
                'id' => $file->getId(),
                'name' => $file->getOriginalName(),
                'size' => $file->getSize(),
                'uploadedAt' => $file->getUploadedAt()->format(DATE_ATOM),
                'downloadUrl' => sprintf('/orders/%d/documents/%d/download', $order->getId(), $file->getId()),
            ] : null,
            'workflow' => $workflow ? [
                'id' => $workflow->getId(),
                'status' => $workflow->getStatus(),
            ] : null,
            'approvalReset' => $approvalReset,
            'updatedAt' => $km?->getUpdatedAt()->format(DATE_ATOM),
            'updatedBy' => $km?->getUpdatedBy()?->getFullName(),
            'permissions' => [
                'canEdit' => $this->access->canManageKm($user),
                'canDelete' => $deleteCheck['canDelete'],
                'deleteDisabledReason' => $deleteCheck['reason'],
            ],
        ];
    }
}
