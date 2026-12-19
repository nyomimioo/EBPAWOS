<?php

namespace App\Services;

use App\Contracts\WorkflowRuleEvaluatorInterface;
use App\Models\Request;
use App\Models\WorkflowRule;
use App\Models\WorkflowRuleCondition;
use App\Models\WorkflowRuleSet;
use App\Models\WorkflowVersion;
use App\Support\Workflow\WorkflowConditionFieldRegistry;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class WorkflowRuleEvaluatorService implements WorkflowRuleEvaluatorInterface
{
    public function __construct(
        protected WorkflowConditionFieldRegistry $fieldRegistry
    ) {}

    public function resolveWorkflowVersion(Request $request): WorkflowVersion
    {
        $request->loadMissing('requestType');

        if (! $request->requestType) {
            throw new RuntimeException(
                'Cannot evaluate workflow rules because the request type is unavailable.'
            );
        }

        $ruleSet = WorkflowRuleSet::query()
            ->where('request_type_id', $request->request_type_id)
            ->where('is_active', true)
            ->with([
                'rules' => function ($query) {
                    $query->where('is_active', true)
                        ->whereHas('workflowVersion.status', function ($statusQuery) {
                            $statusQuery
                                ->where('value_code', 'PUBLISHED')
                                ->whereHas('category', function ($categoryQuery) {
                                    $categoryQuery->where(
                                        'category_code',
                                        'WORKFLOW_VERSION_STATUS'
                                    );
                                });
                        })
                        ->orderBy('priority')
                        ->orderBy('id')
                        ->with([
                            'conditions' => function ($conditionQuery) {
                                $conditionQuery->orderBy('condition_order');
                            },
                            'workflowVersion.status',
                            'workflowVersion.workflow',
                        ]);
                },
                'defaultWorkflowVersion.status',
                'defaultWorkflowVersion.workflow',
            ])
            ->first();

        if (! $ruleSet) {
            throw new RuntimeException(
                'No active workflow rule set is configured for this request type.'
            );
        }

        foreach ($ruleSet->rules as $rule) {
            if ($this->ruleMatches($rule, $request)) {
                return $this->validateSelectedVersion(
                    $rule->workflowVersion,
                    $request,
                    'matching rule: '.$rule->rule_name
                );
            }
        }

        return $this->validateSelectedVersion(
            $ruleSet->defaultWorkflowVersion,
            $request,
            'default workflow version'
        );
    }

    protected function ruleMatches(WorkflowRule $rule, Request $request): bool
    {
        $conditions = $rule->conditions;

        // A rule without conditions must not match automatically.
        if ($conditions->isEmpty()) {
            return false;
        }

        foreach ($conditions as $condition) {
            if (! $this->conditionMatches($condition, $request)) {
                return false;
            }
        }

        return true;
    }

    protected function conditionMatches(
        WorkflowRuleCondition $condition,
        Request $request
    ): bool {
        $requestData = $request->request_data ?? [];

        if (! is_array($requestData)) {
            return false;
        }

        $field = $this->fieldRegistry->getField(
            $request->requestType->type_name,
            $condition->field_key
        );

        if (! $field || ! array_key_exists($condition->field_key, $requestData)) {
            return false;
        }

        $actualValue = $requestData[$condition->field_key];

        if ($actualValue === null || is_array($actualValue) || is_object($actualValue)) {
            return false;
        }

        $type = $field['type'];
        $operator = $condition->operator;
        $expectedValue = $condition->condition_value;
        $expectedValueTo = $condition->condition_value_to;

        if (! array_key_exists(
            $operator,
            $this->fieldRegistry->getOperatorsForType($type)
        )) {
            return false;
        }

        try {
            return match ($type) {
                'string' => $this->compareString(
                    (string) $actualValue,
                    $operator,
                    (string) $expectedValue
                ),
                'integer' => $this->compareNumeric(
                    $actualValue,
                    $operator,
                    $expectedValue,
                    $expectedValueTo,
                    true
                ),
                'decimal' => $this->compareNumeric(
                    $actualValue,
                    $operator,
                    $expectedValue,
                    $expectedValueTo,
                    false
                ),
                'date' => $this->compareDate(
                    (string) $actualValue,
                    $operator,
                    (string) $expectedValue,
                    $expectedValueTo
                ),
                'time' => $this->compareTime(
                    (string) $actualValue,
                    $operator,
                    (string) $expectedValue
                ),
                default => false,
            };
        } catch (\Throwable $exception) {
            Log::warning('Workflow condition evaluation failed.', [
                'condition_id' => $condition->id,
                'request_id' => $request->id,
                'message' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    protected function compareString(
        string $actual,
        string $operator,
        string $expected
    ): bool {
        return match ($operator) {
            'EQUALS' => mb_strtolower(trim($actual)) === mb_strtolower(trim($expected)),
            'NOT_EQUALS' => mb_strtolower(trim($actual)) !== mb_strtolower(trim($expected)),
            'CONTAINS' => mb_stripos($actual, $expected) !== false,
            default => false,
        };
    }

    protected function compareNumeric(
        mixed $actual,
        string $operator,
        string $expected,
        ?string $expectedTo,
        bool $integer
    ): bool {
        if (! is_numeric($actual) || ! is_numeric($expected)) {
            return false;
        }

        if ($integer && (
            filter_var($actual, FILTER_VALIDATE_INT) === false ||
            filter_var($expected, FILTER_VALIDATE_INT) === false
        )) {
            return false;
        }

        $actualNumber = (float) $actual;
        $expectedNumber = (float) $expected;

        return match ($operator) {
            'EQUALS' => $actualNumber == $expectedNumber,
            'NOT_EQUALS' => $actualNumber != $expectedNumber,
            'GREATER_THAN' => $actualNumber > $expectedNumber,
            'LESS_THAN' => $actualNumber < $expectedNumber,
            'BETWEEN' => $expectedTo !== null
                && is_numeric($expectedTo)
                && (! $integer || filter_var($expectedTo, FILTER_VALIDATE_INT) !== false)
                && $actualNumber >= $expectedNumber
                && $actualNumber <= (float) $expectedTo,
            default => false,
        };
    }

    protected function compareDate(
        string $actual,
        string $operator,
        string $expected,
        ?string $expectedTo
    ): bool {
        $actualDate = $this->parseDate($actual);
        $expectedDate = $this->parseDate($expected);

        if (! $actualDate || ! $expectedDate) {
            return false;
        }

        return match ($operator) {
            'EQUALS' => $actualDate === $expectedDate,
            'BEFORE' => $actualDate < $expectedDate,
            'AFTER' => $actualDate > $expectedDate,
            'BETWEEN' => $expectedTo !== null
                && ($endDate = $this->parseDate($expectedTo)) !== null
                && $actualDate >= $expectedDate
                && $actualDate <= $endDate,
            default => false,
        };
    }

    protected function compareTime(
        string $actual,
        string $operator,
        string $expected
    ): bool {
        $actualTime = $this->parseTime($actual);
        $expectedTime = $this->parseTime($expected);

        if (! $actualTime || ! $expectedTime) {
            return false;
        }

        return match ($operator) {
            'EQUALS' => $actualTime === $expectedTime,
            'BEFORE' => $actualTime < $expectedTime,
            'AFTER' => $actualTime > $expectedTime,
            default => false,
        };
    }

    protected function parseDate(string $value): ?string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value
            ? $value
            : null;
    }

    protected function parseTime(string $value): ?string
    {
        $time = \DateTimeImmutable::createFromFormat('!H:i', $value);

        return $time && $time->format('H:i') === $value
            ? $value
            : null;
    }

    protected function validateSelectedVersion(
        ?WorkflowVersion $version,
        Request $request,
        string $source
    ): WorkflowVersion {
        if (! $version) {
            throw new RuntimeException(
                'No workflow version is configured for the '.$source.'.'
            );
        }

        $version->loadMissing('status', 'workflow');

        $isPublished = $version->status?->value_code === 'PUBLISHED';

        $belongsToRequestType = $version->workflow
            && (int) $version->workflow->request_type_id === (int) $request->request_type_id;

        if (! $isPublished || ! $belongsToRequestType) {
            throw new RuntimeException(
                'The selected workflow version must be Published and belong to the same request type.'
            );
        }

        return $version;
    }
}
