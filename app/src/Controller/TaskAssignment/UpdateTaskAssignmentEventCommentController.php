<?php

namespace App\Controller\TaskAssignment;

use App\Entity\TaskAssignment;
use App\Entity\TaskAssignmentEvent;
use App\Entity\User;
use App\Security\TaskAssignmentAccess;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class UpdateTaskAssignmentEventCommentController extends AbstractController
{
    private const MAX_COMMENT_LENGTH = 4000;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TaskAssignmentAccess $access,
    ) {
    }

    #[Route('/api/task-assignments/{id}/events/{eventId}', requirements: ['id' => '\d+', 'eventId' => '\d+'], methods: ['PUT', 'PATCH'])]
    public function __invoke(int $id, int $eventId, Request $request): JsonResponse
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
            return $this->json(['message' => 'Нет права изменять этот комментарий.'], 403);
        }

        if (!$this->access->isEditableCommentEvent($event)) {
            return $this->json(['message' => 'Комментарий этого события нельзя изменять.'], 422);
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data) || !array_key_exists('comment', $data)) {
            return $this->json(['message' => 'Укажите поле комментария.'], 422);
        }

        $rawComment = $data['comment'];
        if ($rawComment !== null && !is_scalar($rawComment)) {
            return $this->json(['message' => 'Некорректный формат комментария.'], 422);
        }

        $comment = $rawComment !== null ? trim((string) $rawComment) : '';
        if (mb_strlen($comment) > self::MAX_COMMENT_LENGTH) {
            return $this->json([
                'message' => sprintf('Комментарий не должен превышать %d символов.', self::MAX_COMMENT_LENGTH),
            ], 422);
        }

        $event->setComment($comment === '' ? null : $comment);
        $assignment->touch();
        $this->entityManager->flush();

        return $this->json([
            'id' => $event->getId(),
            'comment' => $event->getComment(),
            'deleted' => $event->getComment() === null,
        ]);
    }
}
