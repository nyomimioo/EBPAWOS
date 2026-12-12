<?php

namespace App\Services;

use App\Contracts\WorkflowRuleConditionRepositoryInterface;
use App\Contracts\WorkflowRuleConditionServiceInterface;
use App\Models\AuditLog;
use App\Models\WorkflowRule;
use App\Models\WorkflowRuleCondition;
use App\Models\WorkflowVersion;
use App\Models\User;
use App\Support\Workflow\WorkflowConditionFieldRegistry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkflowRuleConditionService implements WorkflowRuleConditionServiceInterface
{
    public function __construct(
        protected WorkflowRuleConditionRepositoryInterface $conditionRepository,
        protected WorkflowConditionFieldRegistry $fieldRegistry
    ) {}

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

            // Move existing rows to temporary negative positions first to avoid
            // collisions with the unique (workflow_rule_id, condition_order) index.
            foreach ($conditions as $condition) {
                $condition->update([
                    'condition_order' => -((int) $condition->id),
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
        $version = WorkflowVersion::query()
            ->with('status')
            ->lockForUpdate()
            ->findOrFail($rule->workflow_version_id);

        if ($version->status?->value_code !== 'DRAFT') {
            abort(403, 'Conditions can only be changed while the workflow version is in Draft status.');
        }

        return WorkflowRule::query()
            ->where('workflow_version_id', $version->id)
            ->with(['workflowVersion.workflow.requestType'])
            ->lockForUpdate()
            ->findOrFail($rule->id);
    }

    protected function validateConditionData(
        WorkflowRule $rule,
        array $data
    ): array {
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

        $operator = strtoupper((string) ($data['operator'] ?? ''));
        $allowedOperators = $this->fieldRegistry->getOperatorsForField(
            $requestTypeName,
            $fieldKey
        );

        if (!array_key_exists($operator, $allowedOperators)) {
            throw ValidationException::withMessages([
                'operator' => 'The selected operator is not supported for this field.',
            ]);
        }

        $type = $field['type'];

        $valueRules = match ($type) {
            'string' => ['required', 'string', 'max:255'],
            'integer' => ['required', 'integer'],
            'decimal' => ['required', 'numeric'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            default => ['required', 'string', 'max:255'],
        };

        $rules = [
            'field_key' => ['required', 'string', 'max:100'],
            'operator' => ['required', 'string', 'max:30'],
            'condition_value' => $valueRules,
            'condition_value_to' => [
                $operator === 'BETWEEN' ? 'required' : 'nullable',
                ...array_slice($valueRules, 1),
            ],
        ];

        $validated = validator($data, $rules)->validate();

        if ($operator === 'BETWEEN') {
            $first = $validated['condition_value'];
            $second = $validated['condition_value_to'];

            $isInvalidRange = match ($type) {
                'integer', 'decimal' => (float) $first > (float) $second,
                'date', 'time' => strcmp($first, $second) > 0,
                default => false,
            };

            if ($isInvalidRange) {
                throw ValidationException::withMessages([
                    'condition_value_to' => 'The ending value must not be less than the starting value.',
                ]);
            }
        } else {
            $validated['condition_value_to'] = null;
        }

        return [
            'field_key' => $validated['field_key'],
            'operator' => $operator,
            'condition_value' => (string) $validated['condition_value'],
            'condition_value_to' => isset($validated['condition_value_to'])
                ? (string) $validated['condition_value_to']
                : null,
        ];
    }

    protected function normalizeConditionOrder(int $ruleId): void
    {
        $conditions = WorkflowRuleCondition::query()
            ->where('workflow_rule_id', $ruleId)
            ->orderBy('condition_order')
            ->lockForUpdate()
            ->get();

        foreach ($conditions as $index => $condition) {
            $condition->update([
                'condition_order' => -((int) $condition->id),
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
