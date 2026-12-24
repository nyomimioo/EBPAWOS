<?php

namespace App\Services;

use App\Contracts\WorkflowRuleEvaluatorInterface;
use App\Models\ApprovalRoute;
use App\Models\Request;
use App\Models\WorkflowRule;
use App\Models\WorkflowRuleCondition;
use App\Models\WorkflowRuleSet;
use App\Models\WorkflowVersion;
use App\Support\RequestForms\ComputedFieldCalculatorRegistry;
use App\Support\Workflow\WorkflowConditionOperatorRegistry;
use App\Support\Workflow\WorkflowConditionFieldRegistry;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class WorkflowRuleEvaluatorService implements WorkflowRuleEvaluatorInterface
{
    protected WorkflowConditionOperatorRegistry $operatorRegistry;

    protected WorkflowConditionDefinitionValidator $conditionValidator;
    protected ComputedFieldCalculatorRegistry $calculatorRegistry;

    public function __construct(
        protected WorkflowConditionFieldRegistry $fieldRegistry,
        ?WorkflowConditionOperatorRegistry $operatorRegistry = null,
        ?WorkflowConditionDefinitionValidator $conditionValidator = null,
        ?ComputedFieldCalculatorRegistry $calculatorRegistry = null
    ) {
        $this->operatorRegistry = $operatorRegistry
            ?? app(WorkflowConditionOperatorRegistry::class);
        $this->conditionValidator = $conditionValidator
            ?? app(WorkflowConditionDefinitionValidator::class);
        $this->calculatorRegistry = $calculatorRegistry
            ?? app(ComputedFieldCalculatorRegistry::class);
    }

    public function resolveWorkflowVersion(Request $request): WorkflowVersion
    {
        $request->loadMissing('requestType');

        if (! $request->requestType) {
            throw new RuntimeException(
                'Cannot evaluate workflow rules because the request type is unavailable.'
            );
        }

        $conditionRelations = [
            'conditions' => function ($conditionQuery): void {
                if (Schema::hasColumn('workflow_rule_conditions', 'request_form_field_id')) {
                    $conditionQuery->with('requestFormField.options');
                }
                $conditionQuery->orderBy('condition_order');
            },
            'workflowVersion.status',
            'workflowVersion.workflow',
        ];
        if (Schema::hasTable('workflow_condition_groups')) {
            $conditionRelations[] = 'conditionGroups.conditions.requestFormField.options';
        }

        $ruleSet = WorkflowRuleSet::query()
            ->where('request_type_id', $request->request_type_id)
            ->where('is_active', true)
            ->with([
                'rules' => function ($query) use ($conditionRelations) {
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
                        ->with($conditionRelations);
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

    public function resolveApprovalRoute(
        Request $request,
        WorkflowVersion $version
    ): ApprovalRoute {
        $request->loadMissing('requestType');
        $version->loadMissing('approvalRoutes', 'requestFormSchemaVersion');

        if (
            ! $request->requestType
            || (int) $version->workflow?->request_type_id !== (int) $request->request_type_id
            || (int) $request->request_form_schema_version_id
                !== (int) $version->request_form_schema_version_id
        ) {
            throw new RuntimeException(
                'The request form schema and selected Workflow Version do not match.'
            );
        }

        $rules = WorkflowRule::query()
            ->where('workflow_version_id', $version->id)
            ->where('is_active', true)
            ->with([
                'conditions.requestFormField.options',
                'conditionGroups.conditions.requestFormField.options',
                'targetApprovalRoute',
            ])
            ->orderBy('priority')
            ->orderBy('id')
            ->get();

        foreach ($rules as $rule) {
            if ($this->ruleMatches($rule, $request)) {
                return $this->validateSelectedRoute(
                    $rule->targetApprovalRoute,
                    $version,
                    'matching rule: '.$rule->rule_name
                );
            }
        }

        if (
            $request->requestType->type_name === 'Leave Request'
            && $rules->isNotEmpty()
        ) {
            throw new RuntimeException(
                'No configured Leave Request approval route matched the submitter role and request details; the default route was not used.'
            );
        }

        $defaultRoute = $version->approvalRoutes
            ->first(fn (ApprovalRoute $route): bool => $route->is_default && $route->is_active);

        return $this->validateSelectedRoute(
            $defaultRoute,
            $version,
            'default Approval Route'
        );
    }

    protected function ruleMatches(WorkflowRule $rule, Request $request): bool
    {
        $groups = Schema::hasTable('workflow_condition_groups')
            ? $rule->conditionGroups
            : collect();
        if ($groups->isNotEmpty()) {
            foreach ($groups as $group) {
                if (
                    $group->conditions->isNotEmpty()
                    && $group->conditions->every(
                        fn (WorkflowRuleCondition $condition): bool => $this->conditionMatches(
                            $condition,
                            $request
                        )
                    )
                ) {
                    return true;
                }
            }

            return false;
        }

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
        if (
            $condition->field_key === 'requester_role'
            && $condition->request_form_field_id === null
        ) {
            $request->loadMissing('submittedRole');
            $actualRole = $request->submittedRole?->role_name;
            $expectedRole = (string) $condition->condition_value;

            return $actualRole !== null
                && $condition->operator === 'EQUALS'
                && in_array(
                    $expectedRole,
                    [
                        'Employee/Requester',
                        'Department Manager',
                        'HR Officer',
                        'Finance Officer',
                        'IT Officer',
                    ],
                    true
                )
                && $actualRole === $expectedRole;
        }

        $requestData = $request->request_data ?? [];
        if (! is_array($requestData)) {
            return false;
        }

        $dynamicField = $condition->requestFormField;
        if ($dynamicField) {
            return $this->dynamicConditionMatches(
                $condition,
                $dynamicField,
                $requestData,
                $request
            );
        }

        $field = $this->fieldRegistry->getField(
            $request->requestType->type_name,
            $condition->field_key
        );

        if (! $field) {
            return false;
        }

        $operator = (string) $condition->operator;
        $definition = WorkflowConditionOperatorRegistry::definitionForType(
            $field['type'],
            $operator
        );
        if ($definition === null) {
            return false;
        }

        $isPresent = array_key_exists($condition->field_key, $requestData);
        $actualValue = $isPresent ? $requestData[$condition->field_key] : null;
        $emptyResult = $this->emptyConditionResult($operator, $actualValue, $isPresent);
        if ($emptyResult !== null) {
            return $emptyResult;
        }
        if (! $isPresent || $actualValue === null || is_array($actualValue) || is_object($actualValue)) {
            return false;
        }

        $type = $field['type'];
        $expectedValue = is_scalar($condition->condition_value)
            ? (string) $condition->condition_value
            : '';
        $expectedValueTo = is_scalar($condition->condition_value_to)
            ? (string) $condition->condition_value_to
            : null;
        if (
            in_array($definition['value_mode'], ['single', 'range'], true)
            && (
                $expectedValue === ''
                || ($definition['value_mode'] === 'range' && ($expectedValueTo === null || $expectedValueTo === ''))
            )
        ) {
            return false;
        }

        return match ($type) {
            'string' => $this->compareString(
                (string) $actualValue,
                $operator,
                $expectedValue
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
                $expectedValue,
                $expectedValueTo
            ),
            'time' => $this->compareTime(
                (string) $actualValue,
                $operator,
                $expectedValue,
                $expectedValueTo
            ),
            default => false,
        };
    }

    private function dynamicConditionMatches(
        WorkflowRuleCondition $condition,
        \App\Models\RequestFormField $field,
        array $requestData,
        Request $request
    ): bool {
        $field->loadMissing('schemaVersion', 'options');
        if ((int) $field->request_form_schema_version_id !== (int) $request->request_form_schema_version_id) {
            return false;
        }

        $type = $this->operatorRegistry->typeForField($field);
        $operator = (string) $condition->operator;
        $definition = $this->operatorRegistry->definitionForField($field, $operator);
        if ($type === null || $definition === null) {
            return false;
        }

        $isComputed = $field->source === 'COMPUTED';
        $isPresent = $isComputed || array_key_exists($field->field_key, $requestData);
        $actual = $isComputed
            ? $this->calculatorRegistry->calculate(
                (string) $field->calculator_key,
                $field->validation_config ?? [],
                $requestData
            )
            : ($isPresent ? $requestData[$field->field_key] : null);

        if ($isComputed && $actual === null) {
            return false;
        }

        $emptyResult = $this->emptyConditionResult($operator, $actual, $isPresent);
        if ($emptyResult !== null) {
            return $emptyResult;
        }
        if (! $isPresent || $actual === null || is_array($actual) || is_object($actual)) {
            return false;
        }

        $expected = is_scalar($condition->condition_value)
            ? (string) $condition->condition_value
            : '';
        $expectedTo = is_scalar($condition->condition_value_to)
            ? (string) $condition->condition_value_to
            : null;
        if (
            in_array($definition['value_mode'], ['single', 'range'], true)
            && (
                $expected === ''
                || ($definition['value_mode'] === 'range' && ($expectedTo === null || $expectedTo === ''))
            )
        ) {
            return false;
        }

        if ($type === 'select') {
            $activeValues = $field->options
                ->where('is_active', true)
                ->pluck('option_value')
                ->all();
            if (! in_array((string) $actual, $activeValues, true)) {
                return false;
            }

            if (in_array($operator, ['IN', 'NOT_IN'], true)) {
                $expectedValues = $condition->condition_values;
                if (
                    ! is_array($expectedValues)
                    || $expectedValues === []
                    || array_diff($expectedValues, $activeValues) !== []
                ) {
                    return false;
                }

                $isIncluded = in_array((string) $actual, $expectedValues, true);

                return $operator === 'IN' ? $isIncluded : ! $isIncluded;
            }

            if (! in_array($expected, $activeValues, true)) {
                return false;
            }

            return match ($operator) {
                'EQUALS' => (string) $actual === $expected,
                'NOT_EQUALS' => (string) $actual !== $expected,
                default => false,
            };
        }

        if ($type === 'checkbox') {
            $actualBoolean = $this->normalizeBoolean($actual);
            if ($actualBoolean === null) {
                return false;
            }

            if (in_array($operator, ['IN', 'NOT_IN'], true)) {
                $expectedValues = $condition->condition_values;
                if (
                    ! is_array($expectedValues)
                    || $expectedValues === []
                    || array_diff($expectedValues, ['true', 'false']) !== []
                ) {
                    return false;
                }

                $isIncluded = in_array($actualBoolean, $expectedValues, true);

                return $operator === 'IN' ? $isIncluded : ! $isIncluded;
            }
            if (
                in_array($operator, ['EQUALS', 'NOT_EQUALS'], true)
                && ! in_array($expected, ['true', 'false'], true)
            ) {
                return false;
            }

            return match ($operator) {
                'EQUALS' => $actualBoolean === $expected,
                'NOT_EQUALS' => $actualBoolean !== $expected,
                'IS_SELECTED' => $actualBoolean === 'true',
                'IS_NOT_SELECTED' => $actualBoolean === 'false',
                'IS_TRUE' => $actualBoolean === 'true',
                'IS_FALSE' => $actualBoolean === 'false',
                default => false,
            };
        }

        if ($type === 'string') {
            return $this->compareString((string) $actual, $operator, $expected);
        }

        if ($type === 'integer' || $type === 'decimal') {
            if (! is_numeric($actual) || ! is_numeric($expected)) {
                return false;
            }
            if (
                $type === 'integer'
                && (
                    filter_var($actual, FILTER_VALIDATE_INT) === false
                    || filter_var($expected, FILTER_VALIDATE_INT) === false
                    || ($expectedTo !== null && filter_var($expectedTo, FILTER_VALIDATE_INT) === false)
                )
            ) {
                return false;
            }
            if (
                $operator === 'BETWEEN'
                && ($expectedTo === null || ! is_numeric($expectedTo))
            ) {
                return false;
            }

            $actualString = (string) $actual;
            $firstComparison = $this->conditionValidator->compareConditionValues(
                $field,
                $actualString,
                $expected
            );

            return match ($operator) {
                'EQUALS' => $firstComparison === 0,
                'NOT_EQUALS' => $firstComparison !== 0,
                'GREATER_THAN' => $firstComparison > 0,
                'GREATER_THAN_OR_EQUAL' => $firstComparison >= 0,
                'LESS_THAN' => $firstComparison < 0,
                'LESS_THAN_OR_EQUAL' => $firstComparison <= 0,
                'BETWEEN' => $expectedTo !== null
                    && $firstComparison >= 0
                    && $this->conditionValidator->compareConditionValues(
                        $field,
                        $actualString,
                        $expectedTo
                    ) <= 0,
                default => false,
            };
        }

        if ($type === 'date' || $type === 'time') {
            $actualValue = $type === 'date'
                ? $this->parseDate((string) $actual)
                : $this->parseTime((string) $actual);
            $expectedValue = $type === 'date'
                ? $this->parseDate($expected)
                : $this->parseTime($expected);
            if ($actualValue === null || $expectedValue === null) {
                return false;
            }
            $comparison = strcmp($actualValue, $expectedValue);
            $end = $expectedTo === null
                ? null
                : ($type === 'date'
                    ? $this->parseDate($expectedTo)
                    : $this->parseTime($expectedTo));

            return match ($operator) {
                'EQUALS' => $comparison === 0,
                'ON' => $comparison === 0,
                'BEFORE' => $comparison < 0,
                'AFTER' => $comparison > 0,
                'BETWEEN' => $end !== null
                    && $comparison >= 0
                    && strcmp($actualValue, $end) <= 0,
                default => false,
            };
        }

        return false;
    }

    private function normalizeBoolean(mixed $value): ?string
    {
        return match ($value) {
            true, 1, '1', 'true' => 'true',
            false, 0, '0', 'false' => 'false',
            default => null,
        };
    }

    private function emptyConditionResult(
        string $operator,
        mixed $value,
        bool $isPresent
    ): ?bool {
        if (! in_array($operator, ['IS_EMPTY', 'IS_NOT_EMPTY'], true)) {
            return null;
        }
        if (is_array($value) || is_object($value)) {
            return false;
        }

        $isEmpty = ! $isPresent
            || $value === null
            || (is_string($value) && trim($value) === '');

        return $operator === 'IS_EMPTY' ? $isEmpty : ! $isEmpty;
    }

    private function validateSelectedRoute(
        ?ApprovalRoute $route,
        WorkflowVersion $version,
        string $source
    ): ApprovalRoute {
        if (
            ! $route
            || (int) $route->workflow_version_id !== (int) $version->id
            || ! $route->is_active
        ) {
            throw new RuntimeException(
                'No valid Approval Route is configured for the '.$source.'.'
            );
        }

        return $route;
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
            'NOT_CONTAINS' => mb_stripos($actual, $expected) === false,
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

        $actualNumber = $this->conditionValidator->compareNumericValues(
            (string) $actual,
            $expected
        );
        $endNumber = $expectedTo === null || ! is_numeric($expectedTo)
            ? null
            : $this->conditionValidator->compareNumericValues(
                (string) $actual,
                $expectedTo
            );

        return match ($operator) {
            'EQUALS' => $actualNumber === 0,
            'NOT_EQUALS' => $actualNumber !== 0,
            'GREATER_THAN' => $actualNumber > 0,
            'GREATER_THAN_OR_EQUAL' => $actualNumber >= 0,
            'LESS_THAN' => $actualNumber < 0,
            'LESS_THAN_OR_EQUAL' => $actualNumber <= 0,
            'BETWEEN' => $endNumber !== null
                && (! $integer || filter_var($expectedTo, FILTER_VALIDATE_INT) !== false)
                && $actualNumber >= 0
                && $endNumber <= 0,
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
            'ON' => $actualDate === $expectedDate,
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
        string $expected,
        ?string $expectedTo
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
            'BETWEEN' => $expectedTo !== null
                && ($endTime = $this->parseTime($expectedTo)) !== null
                && $actualTime >= $expectedTime
                && $actualTime <= $endTime,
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
