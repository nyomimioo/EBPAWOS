<?php

namespace App\Services;

use App\Contracts\WorkflowRuleRepositoryInterface;
use App\Contracts\WorkflowRuleServiceInterface;
use App\Models\AuditLog;
use App\Models\ApprovalRoute;
use App\Models\WorkflowConditionGroup;
use App\Models\User;
use App\Models\WorkflowRule;
use App\Models\WorkflowRuleSet;
use App\Models\WorkflowVersion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class WorkflowRuleService implements WorkflowRuleServiceInterface
{
    public function __construct(
        private WorkflowRuleRepositoryInterface $ruleRepository
    ) {}

    public function getRules(int $versionId): Collection
    {
        return $this->ruleRepository->getByVersion($versionId);
    }

    public function createRule(
        WorkflowVersion $version,
        array $data,
        User $actor,
        string $ip
    ): WorkflowRule {
        return DB::transaction(function () use ($version, $data, $actor, $ip) {
            $version = $this->lockDraftVersion($version);

            $requestTypeId = $version->workflow->request_type_id;

            $ruleSet = WorkflowRuleSet::query()->firstOrCreate(
                ['request_type_id' => $requestTypeId],
                [
                    'is_active' => true,
                    'created_by' => $actor->id,
                ]
            );

            $this->ensurePriorityIsAvailable(
                (int) $version->id,
                (int) $ruleSet->id,
                (int) $data['priority']
            );

            $ruleData = [
                'workflow_rule_set_id' => $ruleSet->id,
                'workflow_version_id' => $version->id,
                'rule_name' => $data['rule_name'],
                'priority' => (int) $data['priority'],
                'is_active' => true,
                'created_by' => $actor->id,
            ];
            if (Schema::hasColumn('workflow_rules', 'target_approval_route_id')) {
                $ruleData['target_approval_route_id'] = $this->targetRouteId(
                    $version,
                    $data['target_approval_route_id'] ?? null
                );
            }

            $rule = $this->ruleRepository->create($ruleData);

            if (Schema::hasTable('workflow_condition_groups')) {
                $rule->conditionGroups()->create(['group_order' => 1]);
            }

            $this->writeAuditLog(
                $actor,
                'WORKFLOW_RULE_CREATED',
                $rule,
                $ip
            );

            return $rule->load(['conditions', 'workflowVersion']);
        });
    }

    public function updateRule(
        WorkflowVersion $version,
        WorkflowRule $rule,
        array $data,
        User $actor,
        string $ip
    ): WorkflowRule {
        return DB::transaction(function () use ($version, $rule, $data, $actor, $ip) {
            $version = $this->lockDraftVersion($version);

            $rule = WorkflowRule::query()
                ->where('workflow_version_id', $version->id)
                ->lockForUpdate()
                ->findOrFail($rule->id);

            $this->ensurePriorityIsAvailable(
                (int) $version->id,
                (int) $rule->workflow_rule_set_id,
                (int) $data['priority'],
                (int) $rule->id
            );

            $ruleData = [
                'rule_name' => $data['rule_name'],
                'priority' => (int) $data['priority'],
            ];
            if (Schema::hasColumn('workflow_rules', 'target_approval_route_id')) {
                $ruleData['target_approval_route_id'] = $this->targetRouteId(
                    $version,
                    $data['target_approval_route_id'] ?? null
                );
            }

            $this->ruleRepository->update($rule, $ruleData);

            $this->writeAuditLog(
                $actor,
                'WORKFLOW_RULE_UPDATED',
                $rule,
                $ip
            );

            return $rule->fresh(['conditions', 'workflowVersion']);
        });
    }

    private function targetRouteId(WorkflowVersion $version, mixed $routeId): ?int
    {
        if (! Schema::hasTable('approval_routes')) {
            return null;
        }

        $route = $routeId === null
            ? $version->approvalRoutes()->where('is_default', true)->where('is_active', true)->first()
            : $version->approvalRoutes()
                ->whereKey($routeId)
                ->where('is_active', true)
                ->first();

        if (! $route) {
            throw ValidationException::withMessages([
                'target_approval_route_id' => 'Choose an active Approval Route belonging to this Workflow Version.',
            ]);
        }

        return (int) $route->id;
    }

    public function deactivateRule(
        WorkflowVersion $version,
        WorkflowRule $rule,
        User $actor,
        string $ip
    ): WorkflowRule {
        return $this->changeRuleStatus(
            $version,
            $rule,
            false,
            $actor,
            $ip
        );
    }

    public function reactivateRule(
        WorkflowVersion $version,
        WorkflowRule $rule,
        User $actor,
        string $ip
    ): WorkflowRule {
        return $this->changeRuleStatus(
            $version,
            $rule,
            true,
            $actor,
            $ip
        );
    }

    private function changeRuleStatus(
        WorkflowVersion $version,
        WorkflowRule $rule,
        bool $isActive,
        User $actor,
        string $ip
    ): WorkflowRule {
        return DB::transaction(function () use (
            $version,
            $rule,
            $isActive,
            $actor,
            $ip
        ) {
            $version = $this->lockDraftVersion($version);
            $rule = WorkflowRule::query()
                ->where('workflow_version_id', $version->id)
                ->lockForUpdate()
                ->findOrFail($rule->id);

            if ((bool) $rule->is_active === $isActive) {
                return $rule->load(['conditions', 'workflowVersion']);
            }

            $rule->update(['is_active' => $isActive]);

            $action = $isActive
                ? 'WORKFLOW_RULE_ACTIVATED'
                : 'WORKFLOW_RULE_DEACTIVATED';

            $this->writeAuditLog($actor, $action, $rule, $ip);

            return $rule->fresh(['conditions', 'workflowVersion']);
        });
    }

    private function lockDraftVersion(WorkflowVersion $version): WorkflowVersion
    {
        $version = WorkflowVersion::query()
            ->with(['status', 'workflow'])
            ->lockForUpdate()
            ->findOrFail($version->id);

        if ($version->status?->value_code !== 'DRAFT') {
            throw ValidationException::withMessages([
                'workflow_rule' => 'Only Draft workflow versions can have their rules created or updated.',
            ]);
        }

        return $version;
    }

    private function ensurePriorityIsAvailable(
        int $versionId,
        int $ruleSetId,
        int $priority,
        ?int $exceptRuleId = null
    ): void {
        $query = WorkflowRule::query()
            ->where('workflow_version_id', $versionId)
            ->where('priority', $priority);

        if ($exceptRuleId !== null) {
            $query->where('id', '!=', $exceptRuleId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'priority' => 'This priority is already used by another rule in this workflow version.',
            ]);
        }

        if (
            Schema::hasIndex(
                'workflow_rules',
                'workflow_rules_rule_set_priority_unique',
                'unique'
            )
            && WorkflowRule::query()
                ->where('workflow_rule_set_id', $ruleSetId)
                ->where('priority', $priority)
                ->where('workflow_version_id', '!=', $versionId)
                ->exists()
        ) {
            throw ValidationException::withMessages([
                'priority' => 'This priority is already used by another version until version-scoped priorities are enabled.',
            ]);
        }
    }

    private function writeAuditLog(
        User $actor,
        string $action,
        WorkflowRule $rule,
        string $ip
    ): void {
        AuditLog::create([
            'user_id' => $actor->id,
            'action' => $action,
            'module' => 'WORKFLOW',
            'description' => "{$action}: {$rule->rule_name}",
            'target_type' => WorkflowRule::class,
            'target_id' => $rule->id,
            'ip_address' => $ip,
        ]);
    }
}
