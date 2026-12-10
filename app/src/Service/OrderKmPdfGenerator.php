<?php

namespace App\Service;

use App\Entity\OrderKm;
use App\Entity\OrderKmItem;
use App\Entity\ProductionOrder;
use App\Entity\User;
use Dompdf\Dompdf;
use Dompdf\Options;

final class OrderKmPdfGenerator
{
    public function generate(ProductionOrder $order, OrderKm $km, ?User $actor): string
    {
        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('tempDir', sys_get_temp_dir());
        $options->set('fontCache', sys_get_temp_dir());

        $dompdf = new Dompdf($options);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->loadHtml($this->renderHtml($order, $km, $actor), 'UTF-8');
        $dompdf->render();

        return $dompdf->output();
    }

    public function defaultBaseTitle(ProductionOrder $order): string
    {
        $number = trim((string) ($order->getNumber() ?? ''));
        $suffix = $number !== '' ? preg_replace('/[\\\\\/:*?"<>|]+/u', '_', $number) : ('order_' . $order->getId());

        return sprintf('KM_%s', $suffix);
    }

    public function buildFileName(ProductionOrder $order, OrderKm $km): string
    {
        $rawTitle = preg_replace('/\.pdf$/iu', '', trim($km->getTitle())) ?? '';
        $safe = trim((string) preg_replace('/[\\\\\/:*?"<>|]+/u', '_', $rawTitle));

        if ($safe === '') {
            $safe = $this->defaultBaseTitle($order);
        }

        if (mb_strlen($safe) > 240) {
            $safe = mb_substr($safe, 0, 240);
        }

        return $safe . '.pdf';
    }

    private function renderHtml(ProductionOrder $order, OrderKm $km, ?User $actor): string
    {
        $esc = static fn (?string $value): string => htmlspecialchars(
            ($value === null || trim($value) === '') ? OrderKmDiffBuilder::EMPTY_LABEL : $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

        $kmTitle = trim($km->getTitle()) !== '' ? $km->getTitle() : $this->defaultBaseTitle($order);
        $orderNumber = $order->getNumber() ?: ('№' . $order->getId());
        $generatedAt = (new \DateTimeImmutable())->format('d.m.Y H:i');
        $author = $actor?->getFullName() ?: OrderKmDiffBuilder::EMPTY_LABEL;

        $headers = ['№', 'Тип профиля'];
        foreach (OrderKmItem::MANUAL_FIELDS as $label) {
            $headers[] = $label;
        }

        $theadCells = '';
        foreach ($headers as $index => $header) {
            $class = $index === 0 ? ' class="col-num"' : ($index === 1 ? ' class="col-part"' : '');
            $theadCells .= '<th' . $class . '>' . $esc($header) . '</th>';
        }

        $tbodyRows = '';
        $rowNum = 1;
        foreach ($km->getItems() as $item) {
            $part = $item->getPart();
            $partLabel = $part ? OrderKmDiffBuilder::formatPartLabel($part) : OrderKmDiffBuilder::EMPTY_LABEL;

            $cells = '<td class="col-num">' . $rowNum++ . '</td>';
            $cells .= '<td class="col-part">' . $esc($partLabel) . '</td>';

            foreach (array_keys(OrderKmItem::MANUAL_FIELDS) as $field) {
                $cells .= '<td>' . $esc($item->getFieldValue($field)) . '</td>';
            }

            $tbodyRows .= '<tr>' . $cells . '</tr>';
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8">
<style>
  @page { size: A4 landscape; margin: 10mm 8mm; }
  body { font-family: "DejaVu Sans", sans-serif; font-size: 7.5pt; color: #17202a; margin: 0; }
  .header { margin-bottom: 10px; }
  .title { font-size: 12pt; font-weight: bold; margin: 0 0 4px 0; }
  .meta { font-size: 8pt; color: #4a5568; margin: 0; }
  table { width: 100%; border-collapse: collapse; table-layout: fixed; }
  thead { display: table-header-group; }
  tr { page-break-inside: avoid; }
  th, td { border: 0.6pt solid #94a3b8; padding: 4px 3px; text-align: left; vertical-align: top; word-wrap: break-word; overflow-wrap: break-word; }
  th { background: #eef4ff; font-weight: bold; text-align: center; font-size: 7pt; }
  .col-num { width: 22px; text-align: center; }
  .col-part { width: 95px; font-weight: bold; }
</style>
</head>
<body>
  <div class="header">
    <p class="title">{$esc($kmTitle)}</p>
    <p class="meta">Заказ {$esc($orderNumber)} — {$esc($order->getName())} &nbsp;|&nbsp; Сформировано: {$esc($generatedAt)} &nbsp;|&nbsp; Автор: {$esc($author)} &nbsp;|&nbsp; Позиций: {$km->getItems()->count()}</p>
  </div>
  <table>
    <thead><tr>{$theadCells}</tr></thead>
    <tbody>{$tbodyRows}</tbody>
  </table>
</body>
</html>
HTML;
    }
}
