<?php

namespace App\Controller\TaskAssignment;

use App\Entity\TaskAssignment;
use App\Entity\TaskAssignmentEvent;
use App\Entity\User;
use App\Security\TaskAssignmentAccess;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class DeleteTaskAssignmentEventCommentController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TaskAssignmentAccess $access,
    ) {
    }

    #[Route('/api/task-assignments/{id}/events/{eventId}', requirements: ['id' => '\d+', 'eventId' => '\d+'], methods: ['DELETE'])]
    public function __invoke(int $id, int $eventId): JsonResponse
    {
        $user = $this->getUser();
        $user = $user instanceof User ? $user : null;

        $assignment = $this->entityManager->getRepository(TaskAssignment::class)->find($id);
        if (!$assignment instanceof TaskAssignment || !$this->access->canView($assignment, $user)) {
            return $this->json(['message' => 'Поручение не найдено.'], 404);
        }

        $event = $this->entityManager->getRepository(TaskAssignmentEvent::class)->find($eventId);
        if (!$event instanceof TaskAssignmentEvent || $event->getAssignment()?->getId() !== $assignment->getId()) {
            return $this->json(['message' => 'Комментарий не найден.'], 404);
        }

        if (!$this->access->canManageEventComment($assignment, $event, $user)) {
            return $this->json(['message' => 'Нет права удалять этот комментарий.'], 403);
        }

        if (!$this->access->isEditableCommentEvent($event)) {
            return $this->json(['message' => 'Комментарий этого события нельзя удалять.'], 422);
        }

        $event->setComment(null);
        $assignment->touch();
        $this->entityManager->flush();

        return $this->json([
            'id' => $event->getId(),
            'comment' => null,
            'deleted' => true,
        ]);
    }
}
