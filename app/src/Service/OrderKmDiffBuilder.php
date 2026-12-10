<?php

namespace App\Service;

use App\Entity\OrderKmItem;
use App\Entity\Part;

final class OrderKmDiffBuilder
{
    public const EMPTY_LABEL = 'Не указано';

    /**
     * @param iterable<OrderKmItem> $items
     * @return list<array<string, mixed>>
     */
    public function snapshotItems(iterable $items): array
    {
        $snapshots = [];
        $rowNumber = 1;

        foreach ($items as $item) {
            $part = $item->getPart();
            $fields = [];

            foreach (array_keys(OrderKmItem::MANUAL_FIELDS) as $field) {
                $fields[$field] = $item->getFieldValue($field);
            }

            $snapshots[] = [
                'id' => $item->getId(),
                'rowNumber' => $rowNumber++,
                'partId' => $part?->getId(),
                'partLabel' => $part ? self::formatPartLabel($part) : self::EMPTY_LABEL,
                'fields' => $fields,
            ];
        }

        return $snapshots;
    }

    /**
     * @param list<array<string, mixed>> $before
     * @param list<array<string, mixed>> $after
     * @return array{
     *     hasChanges: bool,
     *     titleChange: ?array{oldValue: string, newValue: string},
     *     summary: array{added: int, updated: int, removed: int, titleChanged: bool},
     *     added: list<array<string, mixed>>,
     *     updated: list<array<string, mixed>>,
     *     removed: list<array<string, mixed>>
     * }
     */
    public function build(
        array $before,
        array $after,
        ?string $oldTitle = null,
        ?string $newTitle = null,
    ): array {
        $titleChange = ($oldTitle !== null && $newTitle !== null && $oldTitle !== $newTitle)
            ? ['oldValue' => $oldTitle, 'newValue' => $newTitle]
            : null;

        $beforeById = [];
        foreach ($before as $row) {
            if (($row['id'] ?? null) !== null) {
                $beforeById[(int) $row['id']] = $row;
            }
        }

        $afterMatchedIds = [];
        $added = [];
        $updated = [];

        foreach ($after as $row) {
            $id = isset($row['id']) ? (int) $row['id'] : null;

            if ($id === null || !isset($beforeById[$id])) {
                $added[] = [
                    'rowNumber' => $row['rowNumber'],
                    'partLabel' => $row['partLabel'],
                    'fields' => $this->formatFields($row['fields']),
                ];
                continue;
            }

            $afterMatchedIds[$id] = true;
            $prev = $beforeById[$id];
            $changes = [];

            if (($prev['partId'] ?? null) !== ($row['partId'] ?? null)) {
                $changes[] = [
                    'field' => 'part',
                    'label' => 'Тип профиля',
                    'oldValue' => $prev['partLabel'] ?? self::EMPTY_LABEL,
                    'newValue' => $row['partLabel'] ?? self::EMPTY_LABEL,
                ];
            }

            foreach (OrderKmItem::MANUAL_FIELDS as $field => $label) {
                $oldVal = $prev['fields'][$field] ?? null;
                $newVal = $row['fields'][$field] ?? null;

                if ($oldVal !== $newVal) {
                    $changes[] = [
                        'field' => $field,
                        'label' => $label,
                        'oldValue' => $this->formatValue($oldVal),
                        'newValue' => $this->formatValue($newVal),
                    ];
                }
            }

            if ($changes !== []) {
                $updated[] = [
                    'rowNumber' => $row['rowNumber'],
                    'partLabel' => $row['partLabel'],
                    'changes' => $changes,
                ];
            }
        }

        $removed = [];
        foreach ($before as $row) {
            $id = isset($row['id']) ? (int) $row['id'] : null;
            if ($id === null || !isset($afterMatchedIds[$id])) {
                $removed[] = [
                    'rowNumber' => $row['rowNumber'],
                    'partLabel' => $row['partLabel'],
                    'fields' => $this->formatFields($row['fields']),
                ];
            }
        }

        return [
            'hasChanges' => $titleChange !== null || $added !== [] || $updated !== [] || $removed !== [],
            'titleChange' => $titleChange,
            'summary' => [
                'added' => count($added),
                'updated' => count($updated),
                'removed' => count($removed),
                'titleChanged' => $titleChange !== null,
            ],
            'added' => $added,
            'updated' => $updated,
            'removed' => $removed,
        ];
    }

    public static function formatPartLabel(Part $part): string
    {
        $mark = trim($part->getMarkPosition());
        $name = trim($part->getName());

        if ($mark === '') {
            return $name !== '' ? $name : self::EMPTY_LABEL;
        }

        if ($name === '' || mb_strtolower($mark) === mb_strtolower($name)) {
            return $mark;
        }

        return sprintf('%s — %s', $mark, $name);
    }

    /**
     * @param array<string, ?string> $fields
     * @return list<array{field: string, label: string, value: string}>
     */
    private function formatFields(array $fields): array
    {
        $result = [];

        foreach (OrderKmItem::MANUAL_FIELDS as $field => $label) {
            $result[] = [
                'field' => $field,
                'label' => $label,
                'value' => $this->formatValue($fields[$field] ?? null),
            ];
        }

        return $result;
    }

    private function formatValue(?string $value): string
    {
        return $value === null || trim($value) === '' ? self::EMPTY_LABEL : $value;
    }
}
