<?php

namespace App\Security;

use App\Entity\TaskAssignment;
use App\Entity\TaskAssignmentEvent;
use App\Entity\User;

final class TaskAssignmentAccess
{
    public const LEADERSHIP_ROLES = [
        User::ROLE_ADMIN,
        User::ROLE_GENERAL_DIRECTOR,
        User::ROLE_PRODUCTION_HEAD,
        User::ROLE_DEPARTMENT_HEAD,
        User::ROLE_PTO_HEAD,
        User::ROLE_PO_HEAD,
        User::ROLE_OMTS_HEAD,
        User::ROLE_SALES_HEAD,
        User::ROLE_OTK_HEAD,
        User::ROLE_CRO_HEAD,
        User::ROLE_SSC_HEAD,
        User::ROLE_CPO_HEAD,
        User::ROLE_CZL_HEAD,
        User::ROLE_OSMK_HEAD,
    ];

    public const EDITABLE_COMMENT_EVENT_TYPES = [
        'completed',
        'cancelled',
        'co_executor_done',
        'started',
        'updated',
    ];

    public function __construct(
        private readonly ProductionOrderAccess $orderAccess,
    ) {
    }

    public function canView(TaskAssignment $assignment, ?User $user): bool
    {
        if (!$user || !$this->canViewLinkedOrderDocument($assignment, $user)) {
            return false;
        }

        return $this->hasAnyRole($user, self::LEADERSHIP_ROLES)
            || $assignment->getCreatedBy()?->getId() === $user->getId()
            || $assignment->isExecutor($user);
    }

    public function canManage(TaskAssignment $assignment, ?User $user): bool
    {
        if (!$user || !$this->canViewLinkedOrderDocument($assignment, $user)) {
            return false;
        }

        return $this->hasAnyRole($user, self::LEADERSHIP_ROLES)
            || $assignment->getCreatedBy()?->getId() === $user->getId();
    }

    public function isEditableCommentEvent(TaskAssignmentEvent $event): bool
    {
        return in_array($event->getEventType(), self::EDITABLE_COMMENT_EVENT_TYPES, true);
    }

    public function canManageEventComment(TaskAssignment $assignment, TaskAssignmentEvent $event, ?User $user): bool
    {
        if (!$user || !$this->canView($assignment, $user)) {
            return false;
        }

        $author = $event->getCreatedBy();
        if ($author !== null && $author->getId() === $user->getId()) {
            return true;
        }

        return $this->canManage($assignment, $user);
    }

    public function canEditEventComment(TaskAssignment $assignment, TaskAssignmentEvent $event, ?User $user): bool
    {
        return $this->isEditableCommentEvent($event)
            && $this->canManageEventComment($assignment, $event, $user);
    }

    private function canViewLinkedOrderDocument(TaskAssignment $assignment, User $user): bool
    {
        $source = $assignment->getDocumentWorkflow()?->getProductionOrderFile();

        return !$source || $this->orderAccess->canViewDocument($user, $source->getDocumentType());
    }

    private function hasAnyRole(User $user, array $roles): bool
    {
        foreach ($roles as $role) {
            if ($user->hasRole($role)) {
                return true;
            }
        }

        return false;
    }
}
