<?php

namespace App\Entity;

use App\Repository\OrderKmRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: OrderKmRepository::class)]
#[ORM\Table(name: 'order_kms')]
#[ORM\Index(columns: ['production_order_id'], name: 'idx_order_kms_order')]
#[ORM\UniqueConstraint(name: 'uniq_order_kms_order_title', columns: ['production_order_id', 'title'])]
#[ORM\UniqueConstraint(name: 'uniq_order_kms_generated_file', columns: ['generated_file_id'])]
class OrderKm
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: ProductionOrder::class)]
    #[ORM\JoinColumn(name: 'production_order_id', nullable: false, onDelete: 'CASCADE')]
    private ?ProductionOrder $productionOrder = null;

    #[ORM\Column(length: 255)]
    private string $title = '';

    #[ORM\OneToOne(targetEntity: ProductionOrderFile::class)]
    #[ORM\JoinColumn(name: 'generated_file_id', nullable: true, onDelete: 'SET NULL')]
    private ?ProductionOrderFile $generatedFile = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $createdBy = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $updatedBy = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    /**
     * @var Collection<int, OrderKmItem>
     */
    #[ORM\OneToMany(
        mappedBy: 'orderKm',
        targetEntity: OrderKmItem::class,
        cascade: ['persist', 'remove'],
        orphanRemoval: true
    )]
    #[ORM\OrderBy(['sortOrder' => 'ASC', 'id' => 'ASC'])]
    private Collection $items;

    public function __construct()
    {
        $now = new \DateTimeImmutable();
        $this->createdAt = $now;
        $this->updatedAt = $now;
        $this->items = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProductionOrder(): ?ProductionOrder
    {
        return $this->productionOrder;
    }

    public function setProductionOrder(?ProductionOrder $productionOrder): self
    {
        $this->productionOrder = $productionOrder;

        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): self
    {
        $this->title = trim($title);

        return $this;
    }

    public function getGeneratedFile(): ?ProductionOrderFile
    {
        return $this->generatedFile;
    }

    public function setGeneratedFile(?ProductionOrderFile $generatedFile): self
    {
        $this->generatedFile = $generatedFile;

        return $this;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function setCreatedBy(?User $createdBy): self
    {
        $this->createdBy = $createdBy;

        return $this;
    }

    public function getUpdatedBy(): ?User
    {
        return $this->updatedBy;
    }

    public function setUpdatedBy(?User $updatedBy): self
    {
        $this->updatedBy = $updatedBy;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function touch(): self
    {
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }

    /**
     * @return Collection<int, OrderKmItem>
     */
    public function getItems(): Collection
    {
        return $this->items;
    }

    public function addItem(OrderKmItem $item): self
    {
        if (!$this->items->contains($item)) {
            $this->items->add($item);
            $item->setOrderKm($this);
        }

        return $this;
    }

    public function removeItem(OrderKmItem $item): self
    {
        if ($this->items->removeElement($item) && $item->getOrderKm() === $this) {
            $item->setOrderKm(null);
        }

        return $this;
    }
}
