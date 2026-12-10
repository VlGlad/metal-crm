<?php

namespace App\Service;

use App\Entity\DocumentWorkflow;
use App\Entity\DocumentWorkflowEvent;
use App\Entity\OrderKm;
use App\Entity\OrderKmItem;
use App\Entity\Part;
use App\Entity\ProductionOrder;
use App\Entity\ProductionOrderFile;
use App\Entity\User;
use App\Enum\DocumentType;
use App\Repository\OrderKmRepository;
use App\Repository\PartRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

final class OrderKmSaver
{
    public function __construct(
        private readonly OrderKmRepository $orderKms,
        private readonly PartRepository $parts,
        private readonly EntityManagerInterface $entityManager,
        private readonly ProductionOrderFileStorage $storage,
        private readonly OrderDocumentWorkflowFactory $workflowFactory,
        private readonly ProductionOrderApprovalStatus $approvalStatus,
        private readonly OrderKmPdfGenerator $pdfGenerator,
        private readonly OrderKmDiffBuilder $diffBuilder,
        private readonly OrderKmAuditRecorder $auditRecorder,
        private readonly OrderKmSerializer $serializer,
    ) {
    }

    /**
     * @param list<mixed> $rawItems
     * @return array{error: string, status: int}|array{km: OrderKm, isNew: bool, unchanged: bool, approvalReset: bool}
     */
    public function save(ProductionOrder $order, ?OrderKm $km, string $rawTitle, array $rawItems, ?User $user): array
    {
        $title = $this->normalizeTitle($rawTitle);
        if ($title === '') {
            return ['error' => 'Укажите название КМ.', 'status' => 422];
        }

        if (mb_strlen($title) > 200) {
            return ['error' => 'Название КМ не должно превышать 200 символов.', 'status' => 422];
        }

        if ($this->orderKms->hasDuplicateTitle($order, $title, $km?->getId())) {
            return ['error' => 'КМ с таким названием уже существует в этом заказе.', 'status' => 422];
        }

        $validatedRows = $this->validateAndResolveRows($rawItems);
        if (is_string($validatedRows)) {
            return ['error' => $validatedRows, 'status' => 422];
        }

        $isNew = $km === null;
        $oldTitle = $km?->getTitle();
        $beforeSnapshots = $km ? $this->diffBuilder->snapshotItems($km->getItems()) : [];

        if ($km === null) {
            $km = (new OrderKm())
                ->setProductionOrder($order)
                ->setTitle($title)
                ->setCreatedBy($user)
                ->setUpdatedBy($user);
            $this->entityManager->persist($km);
        }

        $orderedItems = $this->syncItems($km, $validatedRows);
        $diff = $this->diffBuilder->build(
            $beforeSnapshots,
            $this->diffBuilder->snapshotItems($orderedItems),
            $oldTitle,
            $title
        );

        if (!$isNew && !$diff['hasChanges']) {
            return ['km' => $km, 'isNew' => false, 'unchanged' => true, 'approvalReset' => false];
        }

        $km->setTitle($title)->setUpdatedBy($user)->touch();

        $newStoredName = null;
        $oldStoredName = null;
        $approvalReset = false;

        try {
            $pdfBytes = $this->pdfGenerator->generate($order, $km, $user);
            $fileName = $this->pdfGenerator->buildFileName($order, $km);
            $stored = $this->storage->storeContent($pdfBytes, $fileName, 'application/pdf', (int) $order->getId());
            $newStoredName = $stored['storedName'];

            [$oldStoredName, $approvalReset] = $this->syncGeneratedFileAndWorkflow($order, $km, $stored, $user);

            $this->entityManager->wrapInTransaction(function () use ($isNew, $order, $km, $user, $diff): void {
                $this->entityManager->flush();
                $this->auditRecorder->record($isNew ? 'create' : 'update', $order, $km, $user, $diff);
                $this->entityManager->flush();
            });
        } catch (UniqueConstraintViolationException) {
            if ($newStoredName !== null) {
                $this->storage->delete($newStoredName);
            }

            return ['error' => 'КМ с таким названием уже существует в этом заказе.', 'status' => 422];
        } catch (\Throwable $exception) {
            if ($newStoredName !== null) {
                $this->storage->delete($newStoredName);
            }

            return [
                'error' => $exception instanceof \RuntimeException
                    ? $exception->getMessage()
                    : 'Не удалось сохранить КМ и сформировать PDF.',
                'status' => 500,
            ];
        }

        if ($oldStoredName !== null && $oldStoredName !== $newStoredName) {
            $this->storage->delete($oldStoredName);
        }

        return ['km' => $km, 'isNew' => $isNew, 'unchanged' => false, 'approvalReset' => $approvalReset];
    }

    private function normalizeTitle(string $rawTitle): string
    {
        $title = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $rawTitle) ?? $rawTitle;
        $title = trim($title);
        $title = trim((string) preg_replace('/\.pdf$/iu', '', $title));

        return $title;
    }

    /**
     * @param list<array{id: ?int, part: Part, fields: array<string, ?string>}> $validatedRows
     * @return list<OrderKmItem>
     */
    private function syncItems(OrderKm $km, array $validatedRows): array
    {
        $existingById = [];
        foreach ($km->getItems() as $existingItem) {
            if ($existingItem->getId() !== null) {
                $existingById[$existingItem->getId()] = $existingItem;
            }
        }

        $keptIds = [];
        $orderedItems = [];

        foreach ($validatedRows as $index => $row) {
            $itemId = $row['id'];
            if ($itemId !== null && isset($existingById[$itemId]) && !isset($keptIds[$itemId])) {
                $item = $existingById[$itemId];
                $keptIds[$itemId] = true;
            } else {
                $item = new OrderKmItem();
                $km->addItem($item);
                $this->entityManager->persist($item);
            }

            $item->setPart($row['part'])->setSortOrder($index);
            foreach (array_keys(OrderKmItem::MANUAL_FIELDS) as $field) {
                $item->setFieldValue($field, $row['fields'][$field]);
            }
            $orderedItems[] = $item;
        }

        foreach ($existingById as $existingId => $existingItem) {
            if (!isset($keptIds[$existingId])) {
                $km->removeItem($existingItem);
                $this->entityManager->remove($existingItem);
            }
        }

        return $orderedItems;
    }

    /**
     * @param array{originalName: string, storedName: string, mimeType: string, size: int} $stored
     * @return array{?string, bool}
     */
    private function syncGeneratedFileAndWorkflow(
        ProductionOrder $order,
        OrderKm $km,
        array $stored,
        ?User $user,
    ): array {
        $file = $km->getGeneratedFile();

        if (!$file) {
            $file = (new ProductionOrderFile())
                ->setDocumentType(DocumentType::KM_PROJECT)
                ->setOriginalName($stored['originalName'])
                ->setStoredName($stored['storedName'])
                ->setMimeType($stored['mimeType'])
                ->setSize($stored['size'])
                ->setUploadedBy($user);

            $order->addFile($file);
            $this->entityManager->persist($file);
            $this->workflowFactory->create($file);
            $km->setGeneratedFile($file);
            $order->syncApprovalStatus(false)->touch();

            return [null, false];
        }

        $oldStoredName = $file->getStoredName();
        $file
            ->setOriginalName($stored['originalName'])
            ->setStoredName($stored['storedName'])
            ->setMimeType($stored['mimeType'])
            ->setSize($stored['size'])
            ->setUploadedBy($user)
            ->setUploadedAt(new \DateTimeImmutable());

        $approvalReset = false;
        $workflow = $this->serializer->workflowForKm($km);

        if ($workflow && $workflow->getStatus() !== DocumentWorkflow::STATUS_DRAFT) {
            foreach ($workflow->getApprovalSteps() as $step) {
                $step->resetDecision();
            }
            $workflow
                ->setTitle($file->getOriginalName())
                ->setStatus(DocumentWorkflow::STATUS_DRAFT)
                ->setStartedAt(null)
                ->setCompletedAt(null)
                ->touch();
            $workflow->addEvent((new DocumentWorkflowEvent())
                ->setEventType('revised')
                ->setComment('КМ обновлён в конструкторе; PDF перегенерирован, согласование сброшено в черновик.')
                ->setCreatedBy($user));
            $this->approvalStatus->recalculate($order, $workflow);
            $approvalReset = true;
        } elseif ($workflow) {
            $workflow->setTitle($file->getOriginalName())->touch();
            $workflow->addEvent((new DocumentWorkflowEvent())
                ->setEventType('updated')
                ->setComment('Обновлён PDF конструктора КМ.')
                ->setCreatedBy($user));
        }

        $order->touch();

        return [$oldStoredName, $approvalReset];
    }

    /**
     * @param list<mixed> $rawItems
     * @return list<array{id: ?int, part: Part, fields: array<string, ?string>}>|string
     */
    private function validateAndResolveRows(array $rawItems): array|string
    {
        $partIds = [];
        foreach ($rawItems as $index => $row) {
            if (!is_array($row)) {
                return sprintf('Некорректный формат строки №%d.', $index + 1);
            }
            $partId = (int) ($row['partId'] ?? 0);
            if ($partId <= 0) {
                return sprintf('В строке №%d необходимо выбрать деталь (Тип профиля) из справочника.', $index + 1);
            }
            $partIds[] = $partId;
        }

        $partIds = array_values(array_unique($partIds));
        $partsById = [];
        foreach ($this->parts->findBy(['id' => $partIds]) as $part) {
            $partsById[$part->getId()] = $part;
        }

        $resolved = [];
        foreach ($rawItems as $index => $row) {
            $rowNumber = $index + 1;
            $part = $partsById[(int) ($row['partId'] ?? 0)] ?? null;

            if (!$part instanceof Part) {
                return sprintf('В строке №%d выбрана несуществующая деталь.', $rowNumber);
            }

            $fields = [];
            foreach (OrderKmItem::MANUAL_FIELDS as $field => $label) {
                $rawValue = $row[$field] ?? null;
                if ($rawValue !== null && !is_scalar($rawValue)) {
                    return sprintf('Некорректное значение поля «%s» в строке №%d.', $label, $rowNumber);
                }

                $value = $rawValue !== null ? trim((string) $rawValue) : '';
                if (mb_strlen($value) > 120) {
                    return sprintf('Поле «%s» в строке №%d превышает 120 символов.', $label, $rowNumber);
                }

                $fields[$field] = $value === '' ? null : $value;
            }

            $rawId = $row['id'] ?? null;
            $itemId = is_int($rawId) || (is_string($rawId) && ctype_digit($rawId)) ? (int) $rawId : null;

            $resolved[] = [
                'id' => $itemId && $itemId > 0 ? $itemId : null,
                'part' => $part,
                'fields' => $fields,
            ];
        }

        return $resolved;
    }
}
