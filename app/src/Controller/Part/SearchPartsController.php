<?php

namespace App\Controller\Part;

use App\Entity\Part;
use App\Repository\PartRepository;
use App\Service\OrderKmDiffBuilder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class SearchPartsController extends AbstractController
{
    public function __construct(
        private readonly PartRepository $parts,
    ) {
    }

    #[Route('/api/parts', methods: ['GET'])]
    public function __invoke(Request $request): JsonResponse
    {
        $query = trim((string) $request->query->get('q', ''));

        $qb = $this->parts->createQueryBuilder('p')
            ->orderBy('p.markPosition', 'ASC')
            ->addOrderBy('p.name', 'ASC');

        if ($query !== '') {
            $qb->andWhere('LOWER(p.markPosition) LIKE :q OR LOWER(p.name) LIKE :q')
                ->setParameter('q', '%' . mb_strtolower($query) . '%');
        }

        /** @var list<Part> $items */
        $items = $qb->getQuery()->getResult();

        return $this->json([
            'parts' => array_map(
                static fn (Part $part) => [
                    'id' => $part->getId(),
                    'markPosition' => $part->getMarkPosition(),
                    'name' => $part->getName(),
                    'label' => OrderKmDiffBuilder::formatPartLabel($part),
                ],
                $items
            ),
        ]);
    }
}
