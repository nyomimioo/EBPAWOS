<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\WorkflowConditionGroup;
use App\Models\WorkflowRule;
use App\Models\WorkflowVersion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkflowConditionGroupService
{
    public function createGroup(
        WorkflowRule $rule,
        User $actor,
        ?string $ipAddress = null
    ): WorkflowConditionGroup {
        return DB::transaction(function () use ($rule, $actor, $ipAddress): WorkflowConditionGroup {
            $rule = $this->lockDraftRule($rule);
            $group = $rule->conditionGroups()->create([
                'group_order' => (int) $rule->conditionGroups()->max('group_order') + 1,
            ]);
            $this->audit($actor, 'WORKFLOW_CONDITION_GROUP_CREATED', $group, $ipAddress);

            return $group;
        });
    }

    public function moveGroup(
        WorkflowRule $rule,
        WorkflowConditionGroup $group,
        string $direction,
        User $actor,
        ?string $ipAddress = null
    ): void {
        if (! in_array($direction, ['up', 'down'], true)) {
            throw ValidationException::withMessages([
                'direction' => 'Choose whether to move the Condition Group up or down.',
            ]);
        }

        DB::transaction(function () use ($rule, $group, $direction, $actor, $ipAddress): void {
            $rule = $this->lockDraftRule($rule);
            $group = $rule->conditionGroups()
                ->lockForUpdate()
                ->findOrFail($group->id);
            $neighbor = $rule->conditionGroups()
                ->where(
                    'group_order',
                    $direction === 'up' ? '<' : '>',
                    $group->group_order
                )
                ->orderBy('group_order', $direction === 'up' ? 'desc' : 'asc')
                ->lockForUpdate()
                ->first();

            if (! $neighbor) {
                return;
            }

            $groupOrder = (int) $group->group_order;
            $neighborOrder = (int) $neighbor->group_order;
            $tempOrder = (int) $rule->conditionGroups()->max('group_order') + 1;
            $group->update(['group_order' => $tempOrder]);
            $neighbor->update(['group_order' => $groupOrder]);
            $group->update(['group_order' => $neighborOrder]);
            $this->audit($actor, 'WORKFLOW_CONDITION_GROUP_REORDERED', $group, $ipAddress);
        });
    }

    public function deleteGroup(
        WorkflowRule $rule,
        WorkflowConditionGroup $group,
        User $actor,
        ?string $ipAddress = null
    ): void {
        DB::transaction(function () use ($rule, $group, $actor, $ipAddress): void {
            $rule = $this->lockDraftRule($rule);
            $group = $rule->conditionGroups()
                ->withCount('conditions')
                ->lockForUpdate()
                ->findOrFail($group->id);

            if ($group->conditions_count > 0) {
                throw ValidationException::withMessages([
                    'condition_group' => 'Move or delete its conditions before deleting this group.',
                ]);
            }
            if ($rule->conditionGroups()->count() <= 1) {
                throw ValidationException::withMessages([
                    'condition_group' => 'A rule must retain at least one Condition Group.',
                ]);
            }

            $groupId = $group->id;
            $group->delete();
            $this->normalizeOrders($rule);

            AuditLog::create([
                'user_id' => $actor->id,
                'action' => 'WORKFLOW_CONDITION_GROUP_DELETED',
                'module' => 'WORKFLOW',
                'description' => "Deleted Condition Group {$groupId} for rule {$rule->rule_name}.",
                'target_type' => WorkflowConditionGroup::class,
                'target_id' => $groupId,
                'ip_address' => $ipAddress,
            ]);
        });
    }

    private function lockDraftRule(WorkflowRule $rule): WorkflowRule
    {
        $locked = WorkflowRule::query()
            ->whereKey($rule->id)
            ->with('workflowVersion.status')
            ->lockForUpdate()
            ->firstOrFail();
        if ($locked->workflowVersion?->status?->value_code !== 'DRAFT') {
            throw ValidationException::withMessages([
                'condition_group' => 'Condition Groups can only be changed in Draft Workflow Versions.',
            ]);
        }

        return $locked;
    }

    private function normalizeOrders(WorkflowRule $rule): void
    {
        $groups = $rule->conditionGroups()->orderBy('group_order')->get();
        $offset = (int) $groups->max('group_order') + $groups->count() + 1;
        foreach ($groups as $group) {
            $group->update(['group_order' => (int) $group->group_order + $offset]);
        }
        foreach ($groups->values() as $index => $group) {
            $group->update(['group_order' => $index + 1]);
        }
    }

    private function audit(
        User $actor,
        string $action,
        WorkflowConditionGroup $group,
        ?string $ipAddress
    ): void {
        AuditLog::create([
            'user_id' => $actor->id,
            'action' => $action,
            'module' => 'WORKFLOW',
            'description' => "{$action} for rule {$group->workflowRule?->rule_name}.",
            'target_type' => WorkflowConditionGroup::class,
            'target_id' => $group->id,
            'ip_address' => $ipAddress,
        ]);
    }
}
