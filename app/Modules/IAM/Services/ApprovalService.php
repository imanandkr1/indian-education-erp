<?php

declare(strict_types=1);

namespace App\Modules\IAM\Services;

use App\Modules\IAM\Contracts\ApprovalActionHandler;
use App\Modules\IAM\Events\ApprovalDecided;
use App\Modules\IAM\Exceptions\SelfApprovalException;
use App\Modules\IAM\Models\Tenant\ApprovalRequest;
use App\Modules\IAM\Models\Tenant\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * Reusable Maker-Checker Approval Engine (`approval_requests`).
 *
 * Enforces `checker_user_id !== maker_user_id` unconditionally and logs every
 * state transition into the SHA-256 hash-chained Tenant `audit_logs` table.
 */
class ApprovalService
{
    /**
     * @var array<string, class-string<ApprovalActionHandler>>
     */
    private array $handlers = [];

    public function __construct(
        private readonly AuditChainService $auditChainService,
    ) {}

    /**
     * Register a domain handler class for a given action_type.
     *
     * @param  class-string<ApprovalActionHandler>  $handlerClass
     */
    public function registerHandler(string $actionType, string $handlerClass): void
    {
        $this->handlers[$actionType] = $handlerClass;
    }

    /**
     * Cross-module entry point avoiding direct User model imports inside sibling PSR-4 modules.
     *
     * @param  array<string, mixed>  $payload
     */
    public function submitByUserId(
        int $makerUserId,
        string $approvableType,
        int $approvableId,
        string $actionType,
        array $payload,
        string $makerReason,
        ?int $campusId = null,
    ): int {
        /** @var User $maker */
        $maker = User::query()->findOrFail($makerUserId);

        $request = $this->submit(
            maker: $maker,
            approvableType: $approvableType,
            approvableId: $approvableId,
            actionType: $actionType,
            payload: $payload,
            makerReason: $makerReason,
            campusId: $campusId,
        );

        return (int) $request->id;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function submit(
        User $maker,
        string $approvableType,
        int $approvableId,
        string $actionType,
        array $payload,
        string $makerReason,
        ?int $campusId = null,
    ): ApprovalRequest {
        if (trim($makerReason) === '') {
            throw new InvalidArgumentException('Maker reason is mandatory when submitting an approval request.');
        }

        return DB::connection('tenant')->transaction(function () use (
            $maker,
            $approvableType,
            $approvableId,
            $actionType,
            $payload,
            $makerReason,
            $campusId,
        ): ApprovalRequest {
            $request = ApprovalRequest::query()->create([
                'campus_id' => $campusId ?? $maker->default_campus_id,
                'approvable_type' => $approvableType,
                'approvable_id' => $approvableId,
                'action_type' => $actionType,
                'maker_user_id' => $maker->id,
                'status' => ApprovalRequest::STATUS_PENDING,
                'payload_json' => $payload,
                'maker_reason' => trim($makerReason),
            ]);

            $this->auditChainService->recordTenantAudit(
                eventType: 'approval_request_submitted',
                payload: [
                    'approval_request_id' => $request->id,
                    'action_type' => $actionType,
                    'approvable_type' => $approvableType,
                    'approvable_id' => $approvableId,
                    'maker_reason' => $request->maker_reason,
                ],
                actorUserId: (int) $maker->id,
                actorRole: $maker->getRoleNames()->first(),
                campusId: $request->campus_id,
                auditableType: ApprovalRequest::class,
                auditableId: (int) $request->id,
            );

            return $request;
        });
    }

    /**
     * @throws SelfApprovalException|AuthorizationException
     */
    public function approve(ApprovalRequest $request, User $checker, string $checkerReason): ApprovalRequest
    {
        if (trim($checkerReason) === '') {
            throw new InvalidArgumentException('Checker reason is mandatory when approving a request.');
        }

        $this->guardDecisionPreconditions($request, $checker);

        return DB::connection('tenant')->transaction(function () use ($request, $checker, $checkerReason): ApprovalRequest {
            /** @var ApprovalRequest $locked */
            $locked = ApprovalRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ApprovalRequest::STATUS_PENDING) {
                throw new LogicException("ApprovalRequest [{$locked->id}] is not pending (status: {$locked->status}).");
            }

            if ((int) $locked->maker_user_id === (int) $checker->id) {
                throw SelfApprovalException::cannotApproveOwnRequest((int) $checker->id, (int) $locked->id);
            }

            $locked->update([
                'checker_user_id' => $checker->id,
                'status' => ApprovalRequest::STATUS_APPROVED,
                'checker_reason' => trim($checkerReason),
                'decided_at' => now(),
            ]);

            if (isset($this->handlers[$locked->action_type])) {
                /** @var ApprovalActionHandler $handler */
                $handler = app($this->handlers[$locked->action_type]);
                $handler->handleApproved($locked, $checker);
            }

            $this->auditChainService->recordTenantAudit(
                eventType: 'approval_request_approved',
                payload: [
                    'approval_request_id' => $locked->id,
                    'action_type' => $locked->action_type,
                    'maker_user_id' => $locked->maker_user_id,
                    'checker_user_id' => $checker->id,
                    'checker_reason' => $locked->checker_reason,
                ],
                actorUserId: (int) $checker->id,
                actorRole: $checker->getRoleNames()->first(),
                campusId: $locked->campus_id,
                auditableType: ApprovalRequest::class,
                auditableId: (int) $locked->id,
            );

            event(new ApprovalDecided(
                approvalRequestId: (int) $locked->id,
                actionType: $locked->action_type,
                decision: ApprovalRequest::STATUS_APPROVED,
                checkerUserId: (int) $checker->id,
            ));

            return $locked->refresh();
        });
    }

    /**
     * @throws SelfApprovalException|AuthorizationException
     */
    public function reject(ApprovalRequest $request, User $checker, string $checkerReason): ApprovalRequest
    {
        if (trim($checkerReason) === '') {
            throw new InvalidArgumentException('Checker reason is mandatory when rejecting a request.');
        }

        $this->guardDecisionPreconditions($request, $checker);

        return DB::connection('tenant')->transaction(function () use ($request, $checker, $checkerReason): ApprovalRequest {
            /** @var ApprovalRequest $locked */
            $locked = ApprovalRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ApprovalRequest::STATUS_PENDING) {
                throw new LogicException("ApprovalRequest [{$locked->id}] is not pending (status: {$locked->status}).");
            }

            if ((int) $locked->maker_user_id === (int) $checker->id) {
                throw SelfApprovalException::cannotApproveOwnRequest((int) $checker->id, (int) $locked->id);
            }

            $locked->update([
                'checker_user_id' => $checker->id,
                'status' => ApprovalRequest::STATUS_REJECTED,
                'checker_reason' => trim($checkerReason),
                'decided_at' => now(),
            ]);

            $this->auditChainService->recordTenantAudit(
                eventType: 'approval_request_rejected',
                payload: [
                    'approval_request_id' => $locked->id,
                    'action_type' => $locked->action_type,
                    'maker_user_id' => $locked->maker_user_id,
                    'checker_user_id' => $checker->id,
                    'checker_reason' => $locked->checker_reason,
                ],
                actorUserId: (int) $checker->id,
                actorRole: $checker->getRoleNames()->first(),
                campusId: $locked->campus_id,
                auditableType: ApprovalRequest::class,
                auditableId: (int) $locked->id,
            );

            event(new ApprovalDecided(
                approvalRequestId: (int) $locked->id,
                actionType: $locked->action_type,
                decision: ApprovalRequest::STATUS_REJECTED,
                checkerUserId: (int) $checker->id,
            ));

            return $locked->refresh();
        });
    }

    /**
     * @throws SelfApprovalException|AuthorizationException
     */
    private function guardDecisionPreconditions(ApprovalRequest $request, User $checker): void
    {
        if ((int) $request->maker_user_id === (int) $checker->id) {
            throw SelfApprovalException::cannotApproveOwnRequest((int) $checker->id, (int) $request->id);
        }

        if (!$checker->hasPermissionTo('approval.decide') && !$checker->hasAnyRole(['principal', 'organisation_admin', 'academic_coordinator'])) {
            throw new AuthorizationException('User is not authorized to approve or reject Maker-Checker requests.');
        }
    }
}
