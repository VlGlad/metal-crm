<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'order_km_items')]
#[ORM\Index(columns: ['order_km_id'], name: 'idx_order_km_items_order_km')]
#[ORM\Index(columns: ['part_id'], name: 'idx_order_km_items_part')]
class OrderKmItem
{
    public const MANUAL_FIELDS = [
        'profileGost' => 'Гост профиля',
        'steelGrade' => 'Марка стали',
        'steelGost' => 'Гост стали',
        'metal' => 'Металл',
        'totalWeight' => 'Общая масса (т)',
        'totalWeightPlus10' => 'Общая масса (т) 10%',
        'pricePerTon' => 'Цена т',
        'totalMetalPrice' => 'Общая цена металла',
        'sheetWeight' => 'Вес листа',
        'sheetCount' => 'Кол-во листов',
        'unfoldedLength' => 'Длина развертки м',
        'weightPerMeter' => 'Вес 1 п.м',
        'meterCount' => 'Кол-во п/м',
        'area' => 'Площадь м²',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: OrderKm::class, inversedBy: 'items')]
    #[ORM\JoinColumn(name: 'order_km_id', nullable: false, onDelete: 'CASCADE')]
    private ?OrderKm $orderKm = null;

    #[ORM\ManyToOne(targetEntity: Part::class)]
    #[ORM\JoinColumn(name: 'part_id', nullable: false, onDelete: 'RESTRICT')]
    private ?Part $part = null;

    #[ORM\Column]
    private int $sortOrder = 0;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $profileGost = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $steelGrade = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $steelGost = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $metal = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $totalWeight = null;

    #[ORM\Column(name: 'total_weight_plus_10', length: 120, nullable: true)]
    private ?string $totalWeightPlus10 = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $pricePerTon = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $totalMetalPrice = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $sheetWeight = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $sheetCount = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $unfoldedLength = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $weightPerMeter = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $meterCount = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $area = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrderKm(): ?OrderKm
    {
        return $this->orderKm;
    }

    public function setOrderKm(?OrderKm $orderKm): self
    {
        $this->orderKm = $orderKm;

        return $this;
    }

    public function getPart(): ?Part
    {
        return $this->part;
    }

    public function setPart(?Part $part): self
    {
        $this->part = $part;

        return $this;
    }

    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    public function setSortOrder(int $sortOrder): self
    {
        $this->sortOrder = $sortOrder;

        return $this;
    }

    public function getProfileGost(): ?string { return $this->profileGost; }
    public function setProfileGost(?string $value): self { $this->profileGost = self::normalize($value); return $this; }

    public function getSteelGrade(): ?string { return $this->steelGrade; }
    public function setSteelGrade(?string $value): self { $this->steelGrade = self::normalize($value); return $this; }

    public function getSteelGost(): ?string { return $this->steelGost; }
    public function setSteelGost(?string $value): self { $this->steelGost = self::normalize($value); return $this; }

    public function getMetal(): ?string { return $this->metal; }
    public function setMetal(?string $value): self { $this->metal = self::normalize($value); return $this; }

    public function getTotalWeight(): ?string { return $this->totalWeight; }
    public function setTotalWeight(?string $value): self { $this->totalWeight = self::normalize($value); return $this; }

    public function getTotalWeightPlus10(): ?string { return $this->totalWeightPlus10; }
    public function setTotalWeightPlus10(?string $value): self { $this->totalWeightPlus10 = self::normalize($value); return $this; }

    public function getPricePerTon(): ?string { return $this->pricePerTon; }
    public function setPricePerTon(?string $value): self { $this->pricePerTon = self::normalize($value); return $this; }

    public function getTotalMetalPrice(): ?string { return $this->totalMetalPrice; }
    public function setTotalMetalPrice(?string $value): self { $this->totalMetalPrice = self::normalize($value); return $this; }

    public function getSheetWeight(): ?string { return $this->sheetWeight; }
    public function setSheetWeight(?string $value): self { $this->sheetWeight = self::normalize($value); return $this; }

    public function getSheetCount(): ?string { return $this->sheetCount; }
    public function setSheetCount(?string $value): self { $this->sheetCount = self::normalize($value); return $this; }

    public function getUnfoldedLength(): ?string { return $this->unfoldedLength; }
    public function setUnfoldedLength(?string $value): self { $this->unfoldedLength = self::normalize($value); return $this; }

    public function getWeightPerMeter(): ?string { return $this->weightPerMeter; }
    public function setWeightPerMeter(?string $value): self { $this->weightPerMeter = self::normalize($value); return $this; }

    public function getMeterCount(): ?string { return $this->meterCount; }
    public function setMeterCount(?string $value): self { $this->meterCount = self::normalize($value); return $this; }

    public function getArea(): ?string { return $this->area; }
    public function setArea(?string $value): self { $this->area = self::normalize($value); return $this; }

    public function getFieldValue(string $field): ?string
    {
        return match ($field) {
            'profileGost' => $this->profileGost,
            'steelGrade' => $this->steelGrade,
            'steelGost' => $this->steelGost,
            'metal' => $this->metal,
            'totalWeight' => $this->totalWeight,
            'totalWeightPlus10' => $this->totalWeightPlus10,
            'pricePerTon' => $this->pricePerTon,
            'totalMetalPrice' => $this->totalMetalPrice,
            'sheetWeight' => $this->sheetWeight,
            'sheetCount' => $this->sheetCount,
            'unfoldedLength' => $this->unfoldedLength,
            'weightPerMeter' => $this->weightPerMeter,
            'meterCount' => $this->meterCount,
            'area' => $this->area,
            default => null,
        };
    }

    public function setFieldValue(string $field, ?string $value): self
    {
        return match ($field) {
            'profileGost' => $this->setProfileGost($value),
            'steelGrade' => $this->setSteelGrade($value),
            'steelGost' => $this->setSteelGost($value),
            'metal' => $this->setMetal($value),
            'totalWeight' => $this->setTotalWeight($value),
            'totalWeightPlus10' => $this->setTotalWeightPlus10($value),
            'pricePerTon' => $this->setPricePerTon($value),
            'totalMetalPrice' => $this->setTotalMetalPrice($value),
            'sheetWeight' => $this->setSheetWeight($value),
            'sheetCount' => $this->setSheetCount($value),
            'unfoldedLength' => $this->setUnfoldedLength($value),
            'weightPerMeter' => $this->setWeightPerMeter($value),
            'meterCount' => $this->setMeterCount($value),
            'area' => $this->setArea($value),
            default => $this,
        };
    }

    private static function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
