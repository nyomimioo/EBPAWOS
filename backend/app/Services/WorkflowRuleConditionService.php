<?php

namespace App\Services;

use App\Contracts\WorkflowRuleConditionRepositoryInterface;
use App\Contracts\WorkflowRuleConditionServiceInterface;
use App\Models\AuditLog;
use App\Models\RequestFormField;
use App\Models\WorkflowConditionGroup;
use App\Models\WorkflowRule;
use App\Models\WorkflowRuleCondition;
use App\Models\WorkflowVersion;
use App\Models\User;
use App\Support\Workflow\WorkflowConditionFieldRegistry;
use App\Support\Workflow\WorkflowConditionOperatorRegistry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class WorkflowRuleConditionService implements WorkflowRuleConditionServiceInterface
{
    public function __construct(
        protected WorkflowRuleConditionRepositoryInterface $conditionRepository,
        protected WorkflowConditionFieldRegistry $fieldRegistry,
        protected ?WorkflowConditionOperatorRegistry $operatorRegistry = null,
        protected ?WorkflowConditionDefinitionValidator $definitionValidator = null
    ) {
        $this->operatorRegistry ??= app(WorkflowConditionOperatorRegistry::class);
        $this->definitionValidator ??= app(WorkflowConditionDefinitionValidator::class);
    }

    public function getConditions(int $ruleId): Collection
    {
        return $this->conditionRepository->getByRule($ruleId);
    }

    public function createCondition(
        WorkflowRule $rule,
        array $data,
        User $actor,
        string $ip
    ): WorkflowRuleCondition {
        return DB::transaction(function () use ($rule, $data, $actor, $ip) {
            $lockedRule = $this->lockRuleForDraft($rule);
            $validated = $this->validateConditionData($lockedRule, $data);

            $nextOrder = ((int) $lockedRule->conditions()->max('condition_order')) + 1;

            $condition = $this->conditionRepository->create([
                'workflow_rule_id' => $lockedRule->id,
                'condition_order' => $nextOrder,
                ...$validated,
            ]);

            $this->writeAuditLog(
                'WORKFLOW_RULE_CONDITION_CREATED',
                $condition,
                "Created condition {$condition->field_key} for rule {$lockedRule->rule_name}.",
                $actor,
                $ip
            );

            return $condition->fresh();
        });
    }

    public function updateCondition(
        WorkflowRule $rule,
        WorkflowRuleCondition $condition,
        array $data,
        User $actor,
        string $ip
    ): WorkflowRuleCondition {
        return DB::transaction(function () use ($rule, $condition, $data, $actor, $ip) {
            $lockedRule = $this->lockRuleForDraft($rule);

            $lockedCondition = WorkflowRuleCondition::query()
                ->where('workflow_rule_id', $lockedRule->id)
                ->lockForUpdate()
                ->findOrFail($condition->id);

            $validated = $this->validateConditionData($lockedRule, $data);

            $this->conditionRepository->update($lockedCondition, $validated);

            $updated = $lockedCondition->fresh();

            $this->writeAuditLog(
                'WORKFLOW_RULE_CONDITION_UPDATED',
                $updated,
                "Updated condition {$updated->field_key} for rule {$lockedRule->rule_name}.",
                $actor,
                $ip
            );

            return $updated;
        });
    }

    public function deleteCondition(
        WorkflowRule $rule,
        WorkflowRuleCondition $condition,
        User $actor,
        string $ip
    ): void {
        DB::transaction(function () use ($rule, $condition, $actor, $ip) {
            $lockedRule = $this->lockRuleForDraft($rule);

            $lockedCondition = WorkflowRuleCondition::query()
                ->where('workflow_rule_id', $lockedRule->id)
                ->lockForUpdate()
                ->findOrFail($condition->id);

            $fieldKey = $lockedCondition->field_key;

            $this->conditionRepository->delete($lockedCondition);

            $this->normalizeConditionOrder($lockedRule->id);

            $this->writeAuditLog(
                'WORKFLOW_RULE_CONDITION_DELETED',
                $lockedCondition,
                "Deleted condition {$fieldKey} from rule {$lockedRule->rule_name}.",
                $actor,
                $ip
            );
        });
    }

    public function reorderConditions(
        WorkflowRule $rule,
        array $conditionIds,
        User $actor,
        string $ip
    ): Collection {
        return DB::transaction(function () use ($rule, $conditionIds, $actor, $ip) {
            $lockedRule = $this->lockRuleForDraft($rule);

            $conditions = WorkflowRuleCondition::query()
                ->where('workflow_rule_id', $lockedRule->id)
                ->orderBy('condition_order')
                ->lockForUpdate()
                ->get();

            $submittedIds = array_map('intval', $conditionIds);
            $existingIds = $conditions->pluck('id')->map(fn ($id) => (int) $id)->all();

            if (
                count($submittedIds) !== count(array_unique($submittedIds))
                || count($submittedIds) !== count($existingIds)
                || array_diff($submittedIds, $existingIds)
                || array_diff($existingIds, $submittedIds)
            ) {
                throw ValidationException::withMessages([
                    'condition_ids' => 'The submitted order must contain every condition exactly once.',
                ]);
            }

            $temporaryOffset = (int) $conditions->max('condition_order')
                + $conditions->count()
                + 1;
            foreach ($conditions as $condition) {
                $condition->update([
                    'condition_order' => (int) $condition->condition_order + $temporaryOffset,
                ]);
            }

            foreach ($submittedIds as $index => $conditionId) {
                WorkflowRuleCondition::query()
                    ->where('workflow_rule_id', $lockedRule->id)
                    ->whereKey($conditionId)
                    ->update(['condition_order' => $index + 1]);
            }

            $this->writeAuditLog(
                'WORKFLOW_RULE_CONDITIONS_REORDERED',
                $lockedRule,
                "Reordered conditions for rule {$lockedRule->rule_name}.",
                $actor,
                $ip
            );

            return $this->conditionRepository->getByRule($lockedRule->id);
        });
    }

    protected function lockRuleForDraft(WorkflowRule $rule): WorkflowRule
    {
        $relations = ['workflowVersion.workflow.requestType'];
        if (Schema::hasTable('workflow_condition_groups')) {
            $relations[] = 'conditionGroups';
        }
        if (Schema::hasColumn('workflow_versions', 'request_form_schema_version_id')) {
            $relations[] = 'workflowVersion.requestFormSchemaVersion.fields.options';
        }

        $version = WorkflowVersion::query()
            ->with('status')
            ->lockForUpdate()
            ->findOrFail($rule->workflow_version_id);

        if ($version->status?->value_code !== 'DRAFT') {
            abort(403, 'Conditions can only be changed while the workflow version is in Draft status.');
        }

        return WorkflowRule::query()
            ->where('workflow_version_id', $version->id)
            ->with($relations)
            ->lockForUpdate()
            ->findOrFail($rule->id);
    }

    protected function validateConditionData(
        WorkflowRule $rule,
        array $data
    ): array {
        $groupId = $this->conditionGroupId($rule, $data['condition_group_id'] ?? null);
        $fieldKey = $data['field_key'] ?? '';
        $schemaVersionId = $rule->workflowVersion?->request_form_schema_version_id;

        if ($fieldKey === 'requester_role') {
            $requestTypeName = $rule->workflowVersion?->workflow?->requestType?->type_name;
            $value = $data['condition_value'] ?? null;
            if (
                $requestTypeName !== 'Leave Request'
                || ! is_string($value)
                || ! in_array(
                    $value,
                    [
                        'Employee/Requester',
                        'Department Manager',
                        'HR Officer',
                        'Finance Officer',
                        'IT Officer',
                    ],
                    true
                )
                || strtoupper((string) ($data['operator'] ?? '')) !== 'EQUALS'
            ) {
                throw ValidationException::withMessages([
                    'condition_value' => 'Requester Role conditions must equal Employee/Requester, Department Manager, HR Officer, Finance Officer, or IT Officer.',
                ]);
            }

            $validated = $this->definitionValidator->validateLegacy('string', [
                ...$data,
                'operator' => 'EQUALS',
            ]);

            return [
                'condition_group_id' => $groupId,
                'request_form_field_id' => null,
                'field_key' => 'requester_role',
                'operator' => 'EQUALS',
                'condition_value' => $validated['condition_value'],
                'condition_value_to' => null,
                ...(Schema::hasColumn('workflow_rule_conditions', 'condition_values')
                    ? ['condition_values' => null]
                    : []),
            ];
        }

        if ($schemaVersionId !== null) {
            $field = RequestFormField::query()
                ->where('request_form_schema_version_id', $schemaVersionId)
                ->where('field_key', $fieldKey)
                ->with('schemaVersion', 'options')
                ->first();

            if (! $field || ! $this->operatorRegistry->operatorsForField($field)) {
                throw ValidationException::withMessages([
                    'field_key' => 'The selected field is not conditionable in this Workflow Version’s pinned Form Schema.',
                ]);
            }

            $validated = $this->definitionValidator->validate($field, $data);
            if (
                $validated['condition_values'] !== null
                && ! Schema::hasColumn('workflow_rule_conditions', 'condition_values')
            ) {
                throw ValidationException::withMessages([
                    'condition_values' => 'Apply the workflow condition values migration before configuring Is Any Of or Is None Of.',
                ]);
            }

            $conditionData = [
                'condition_group_id' => $groupId,
                'request_form_field_id' => $field->id,
                'field_key' => $field->field_key,
                'operator' => $validated['operator'],
                'condition_value' => $validated['condition_value'],
                'condition_value_to' => $validated['condition_value_to'],
            ];
            if (Schema::hasColumn('workflow_rule_conditions', 'condition_values')) {
                $conditionData['condition_values'] = $validated['condition_values'];
            }

            return $conditionData;
        }

        $requestTypeName = $rule->workflowVersion?->workflow?->requestType?->type_name;

        if (!$requestTypeName) {
            throw ValidationException::withMessages([
                'field_key' => 'The Request Type for this workflow rule could not be determined.',
            ]);
        }

        $fieldKey = $data['field_key'] ?? '';
        $field = $this->fieldRegistry->getField($requestTypeName, $fieldKey);

        if (!$field) {
            throw ValidationException::withMessages([
                'field_key' => 'The selected field is not available for this Request Type.',
            ]);
        }

        $validated = $this->definitionValidator->validateLegacy($field['type'], $data);

        return [
            ...(Schema::hasColumn('workflow_rule_conditions', 'condition_group_id')
                ? ['condition_group_id' => $groupId]
                : []),
            'field_key' => $fieldKey,
            'operator' => strtoupper((string) ($data['operator'] ?? '')),
            'condition_value' => $validated['condition_value'],
            'condition_value_to' => $validated['condition_value_to'],
            ...(Schema::hasColumn('workflow_rule_conditions', 'condition_values')
                ? ['condition_values' => $validated['condition_values']]
                : []),
        ];
    }

    private function conditionGroupId(WorkflowRule $rule, mixed $submittedId): ?int
    {
        if (! Schema::hasTable('workflow_condition_groups')) {
            return null;
        }

        $group = $submittedId === null
            ? $rule->conditionGroups()->orderBy('group_order')->first()
            : $rule->conditionGroups()->whereKey($submittedId)->first();

        if (! $group && $submittedId === null) {
            $group = $rule->conditionGroups()->create([
                'group_order' => 1,
            ]);
        }

        if (! $group) {
            throw ValidationException::withMessages([
                'condition_group_id' => 'Choose a Condition Group belonging to this rule.',
            ]);
        }

        return (int) $group->id;
    }

    protected function normalizeConditionOrder(int $ruleId): void
    {
        $conditions = WorkflowRuleCondition::query()
            ->where('workflow_rule_id', $ruleId)
            ->orderBy('condition_order')
            ->lockForUpdate()
            ->get();

        $offset = (int) $conditions->max('condition_order')
            + $conditions->count()
            + 1;
        foreach ($conditions as $condition) {
            $condition->update([
                'condition_order' => (int) $condition->condition_order + $offset,
            ]);
        }

        foreach ($conditions as $index => $condition) {
            $condition->update([
                'condition_order' => $index + 1,
            ]);
        }
    }

    protected function writeAuditLog(
        string $action,
        WorkflowRuleCondition|WorkflowRule $target,
        string $description,
        User $actor,
        string $ip
    ): void {
        AuditLog::create([
            'user_id' => $actor->id,
            'action' => $action,
            'module' => 'WORKFLOW',
            'description' => $description,
            'target_type' => $target::class,
            'target_id' => $target->id,
            'ip_address' => $ip,
        ]);
    }
}
