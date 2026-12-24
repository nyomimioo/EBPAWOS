<?php

namespace App\Http\Controllers\Web;

use App\Contracts\WorkflowRuleConditionServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflow\StoreWorkflowRuleConditionRequest;
use App\Http\Requests\Workflow\UpdateWorkflowRuleConditionRequest;
use App\Http\Requests\Workflow\ReorderWorkflowRuleConditionsRequest;
use App\Models\Workflow;
use App\Models\WorkflowConditionGroup;
use App\Models\WorkflowVersion;
use App\Models\WorkflowRule;
use App\Models\WorkflowRuleCondition;
use App\Support\Workflow\WorkflowConditionFieldRegistry;
use App\Support\Workflow\WorkflowConditionOperatorRegistry;
use App\Services\WorkflowConditionGroupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class WorkflowRuleConditionController extends Controller
{
    public function __construct(
        protected WorkflowRuleConditionServiceInterface $conditionService,
        protected WorkflowConditionFieldRegistry $fieldRegistry,
        protected WorkflowConditionOperatorRegistry $operatorRegistry,
        protected WorkflowConditionGroupService $groupService
    ) {}

    public function index(
        Workflow $workflow,
        WorkflowVersion $version,
        WorkflowRule $rule
    ): View {
        abort_unless(auth()->user()->can('workflows.view'), 403);

        $this->ensureRuleBelongsToVersion($workflow, $version, $rule);

        $workflow->load('requestType');
        $version->load('status');
        $conditions = $this->conditionService->getConditions($rule->id);
        if (Schema::hasColumn('workflow_rule_conditions', 'request_form_field_id')) {
            $conditions->load('requestFormField.options');
        }

        return view('workflow-rule-conditions.index', [
            'workflow' => $workflow,
            'version' => $version,
            'rule' => $rule,
            'conditions' => $conditions,
            'groups' => Schema::hasTable('workflow_condition_groups')
                ? $rule->conditionGroups()->with('conditions.requestFormField.options')->get()
                : collect(),
        ]);
    }

    public function create(
        Workflow $workflow,
        WorkflowVersion $version,
        WorkflowRule $rule
    ): View {
        abort_unless(auth()->user()->can('workflows.update'), 403);

        $this->ensureRuleBelongsToVersion($workflow, $version, $rule);
        $this->ensureDraft($version);

        $workflow->load('requestType');
        $fields = $this->getFields($workflow, $version);
        $groups = Schema::hasTable('workflow_condition_groups')
            ? $rule->conditionGroups()->orderBy('group_order')->get()
            : collect();
        $selectedGroup = $groups->firstWhere('id', (int) request()->query('group_id'))
            ?? $groups->first();

        return view('workflow-rule-conditions.create', [
            'workflow' => $workflow,
            'version' => $version,
            'rule' => $rule,
            'fields' => $fields,
            'operatorOptions' => $this->getOperatorOptions($fields),
            'operatorDefinitions' => $this->getOperatorDefinitions($fields),
            'groups' => $groups,
            'selectedGroup' => $selectedGroup,
        ]);
    }

    public function store(
        StoreWorkflowRuleConditionRequest $request,
        Workflow $workflow,
        WorkflowVersion $version,
        WorkflowRule $rule
    ): RedirectResponse {
        $this->ensureRuleBelongsToVersion($workflow, $version, $rule);
        $this->ensureDraft($version);

        $this->conditionService->createCondition(
            $rule,
            $request->validated(),
            $request->user(),
            $request->ip()
        );

        return $this->redirectToConditions($workflow, $version, $rule)
            ->with('success', $this->systemMessageText('WORKFLOW_CONDITION_CREATED'));
    }

    public function edit(
        Workflow $workflow,
        WorkflowVersion $version,
        WorkflowRule $rule,
        WorkflowRuleCondition $condition
    ): View {
        abort_unless(auth()->user()->can('workflows.update'), 403);

        $this->ensureRuleBelongsToVersion($workflow, $version, $rule);
        $this->ensureConditionBelongsToRule($rule, $condition);
        $this->ensureDraft($version);

        $workflow->load('requestType');
        $fields = $this->getFields($workflow, $version);
        $groups = Schema::hasTable('workflow_condition_groups')
            ? $rule->conditionGroups()->orderBy('group_order')->get()
            : collect();
        $selectedGroup = $groups->firstWhere('id', $condition->condition_group_id)
            ?? $groups->first();

        return view('workflow-rule-conditions.edit', [
            'workflow' => $workflow,
            'version' => $version,
            'rule' => $rule,
            'condition' => $condition,
            'fields' => $fields,
            'operatorOptions' => $this->getOperatorOptions($fields),
            'operatorDefinitions' => $this->getOperatorDefinitions($fields),
            'groups' => $groups,
            'selectedGroup' => $selectedGroup,
        ]);
    }

    public function update(
        UpdateWorkflowRuleConditionRequest $request,
        Workflow $workflow,
        WorkflowVersion $version,
        WorkflowRule $rule,
        WorkflowRuleCondition $condition
    ): RedirectResponse {
        $this->ensureRuleBelongsToVersion($workflow, $version, $rule);
        $this->ensureConditionBelongsToRule($rule, $condition);
        $this->ensureDraft($version);

        $this->conditionService->updateCondition(
            $rule,
            $condition,
            $request->validated(),
            $request->user(),
            $request->ip()
        );

        return $this->redirectToConditions($workflow, $version, $rule)
            ->with('success', $this->systemMessageText('WORKFLOW_CONDITION_UPDATED'));
    }

    public function destroy(
        Workflow $workflow,
        WorkflowVersion $version,
        WorkflowRule $rule,
        WorkflowRuleCondition $condition
    ): RedirectResponse {
        abort_unless(auth()->user()->can('workflows.update'), 403);

        $this->ensureRuleBelongsToVersion($workflow, $version, $rule);
        $this->ensureConditionBelongsToRule($rule, $condition);
        $this->ensureDraft($version);

        $this->conditionService->deleteCondition(
            $rule,
            $condition,
            request()->user(),
            request()->ip()
        );

        return $this->redirectToConditions($workflow, $version, $rule)
            ->with('success', $this->systemMessageText('WORKFLOW_CONDITION_DELETED'));
    }

    public function reorder(
        ReorderWorkflowRuleConditionsRequest $request,
        Workflow $workflow,
        WorkflowVersion $version,
        WorkflowRule $rule
    ): RedirectResponse {
        $this->ensureRuleBelongsToVersion($workflow, $version, $rule);
        $this->ensureDraft($version);

        $this->conditionService->reorderConditions(
            $rule,
            $request->validated()['condition_ids'],
            $request->user(),
            $request->ip()
        );

        return $this->redirectToConditions($workflow, $version, $rule)
            ->with('success', $this->systemMessageText('WORKFLOW_CONDITION_ORDER_UPDATED'));
    }

    public function storeGroup(
        Request $request,
        Workflow $workflow,
        WorkflowVersion $version,
        WorkflowRule $rule
    ): RedirectResponse {
        abort_unless(auth()->user()->can('workflows.update'), 403);
        $this->ensureRuleBelongsToVersion($workflow, $version, $rule);
        $this->ensureDraft($version);
        $this->groupService->createGroup($rule, $request->user(), $request->ip());

        return $this->redirectToConditions($workflow, $version, $rule)
            ->with('success', $this->systemMessageText('WORKFLOW_CONDITION_GROUP_ADDED'));
    }

    public function moveGroup(
        Request $request,
        Workflow $workflow,
        WorkflowVersion $version,
        WorkflowRule $rule,
        WorkflowConditionGroup $group
    ): RedirectResponse {
        abort_unless(auth()->user()->can('workflows.update'), 403);
        $this->ensureRuleBelongsToVersion($workflow, $version, $rule);
        abort_unless((int) $group->workflow_rule_id === (int) $rule->id, 404);
        $this->ensureDraft($version);
        $validated = $request->validate(['direction' => ['required', 'in:up,down']]);
        $this->groupService->moveGroup(
            $rule,
            $group,
            $validated['direction'],
            $request->user(),
            $request->ip()
        );

        return $this->redirectToConditions($workflow, $version, $rule)
            ->with('success', $this->systemMessageText('WORKFLOW_CONDITION_GROUP_ORDER_UPDATED'));
    }

    public function destroyGroup(
        Request $request,
        Workflow $workflow,
        WorkflowVersion $version,
        WorkflowRule $rule,
        WorkflowConditionGroup $group
    ): RedirectResponse {
        abort_unless(auth()->user()->can('workflows.update'), 403);
        $this->ensureRuleBelongsToVersion($workflow, $version, $rule);
        abort_unless((int) $group->workflow_rule_id === (int) $rule->id, 404);
        $this->ensureDraft($version);
        $this->groupService->deleteGroup(
            $rule,
            $group,
            $request->user(),
            $request->ip()
        );

        return $this->redirectToConditions($workflow, $version, $rule)
            ->with('success', $this->systemMessageText('WORKFLOW_CONDITION_GROUP_DELETED'));
    }

    private function ensureRuleBelongsToVersion(
        Workflow $workflow,
        WorkflowVersion $version,
        WorkflowRule $rule
    ): void {
        abort_unless((int) $version->workflow_id === (int) $workflow->id, 404);
        abort_unless((int) $rule->workflow_version_id === (int) $version->id, 404);
    }

    private function ensureConditionBelongsToRule(
        WorkflowRule $rule,
        WorkflowRuleCondition $condition
    ): void {
        abort_unless((int) $condition->workflow_rule_id === (int) $rule->id, 404);
    }

    private function ensureDraft(WorkflowVersion $version): void
    {
        abort_unless(
            $version->status?->value_code === 'DRAFT',
            403,
            'Conditions can only be managed in Draft workflow versions.'
        );
    }

    private function getFields(Workflow $workflow, WorkflowVersion $version): array
    {
        if (
            Schema::hasColumn('workflow_versions', 'request_form_schema_version_id')
            && $version->request_form_schema_version_id
        ) {
            $schemaVersion = $version->requestFormSchemaVersion()
                ->with('fields.options')
                ->first();
            if (! $schemaVersion) {
                return [];
            }

            $fields = [];
            foreach ($schemaVersion->fields as $field) {
                $operators = $this->operatorRegistry->operatorsForField($field);
                if ($operators === []) {
                    continue;
                }
                $fields[$field->field_key] = [
                    'label' => $field->label,
                    'type' => $this->operatorRegistry->typeForField($field),
                    'field_type' => $field->field_type,
                    'operators' => $operators,
                    'operator_definitions' => $this->operatorRegistry->definitionsForField($field),
                    'options' => $field->options
                        ->where('is_active', true)
                        ->map(fn ($option) => [
                            'value' => $option->option_value,
                            'label' => $option->label,
                        ])
                        ->values()
                        ->all(),
                ];
            }

            $fields = $this->withLeaveRequesterRoleField(
                $fields,
                $workflow->requestType?->type_name
            );

            return $fields;
        }

        $fields = $this->fieldRegistry->getFieldsForRequestType(
            $workflow->requestType->type_name
        );
        foreach ($fields as &$field) {
            $field['operator_definitions'] = WorkflowConditionOperatorRegistry::definitionsForType(
                $field['type']
            );
        }
        unset($field);

        return $this->withLeaveRequesterRoleField(
            $fields,
            $workflow->requestType->type_name
        );
    }

    private function withLeaveRequesterRoleField(array $fields, ?string $requestTypeName): array
    {
        if ($requestTypeName !== 'Leave Request') {
            return $fields;
        }

        $fields['requester_role'] = [
            'label' => 'Requester Role',
            'type' => 'select',
            'field_type' => 'select',
            'operators' => ['EQUALS' => 'Equals'],
            'operator_definitions' => [
                'EQUALS' => ['label' => 'Equals', 'value_mode' => 'single'],
            ],
            'options' => [
                ['value' => 'Employee/Requester', 'label' => 'Employee/Requester'],
                ['value' => 'Department Manager', 'label' => 'Department Manager'],
                ['value' => 'HR Officer', 'label' => 'HR Officer'],
                ['value' => 'Finance Officer', 'label' => 'Finance Officer'],
                ['value' => 'IT Officer', 'label' => 'IT Officer'],
            ],
        ];

        return $fields;
    }

    private function getOperatorOptions(array $fields): array
    {
        $options = [];

        foreach ($fields as $fieldKey => $field) {
            $options[$fieldKey] = $field['operators']
                ?? $this->fieldRegistry->getOperatorsForType($field['type']);
        }

        return $options;
    }

    private function getOperatorDefinitions(array $fields): array
    {
        $definitions = [];
        foreach ($fields as $fieldKey => $field) {
            $definitions[$fieldKey] = $field['operator_definitions']
                ?? WorkflowConditionOperatorRegistry::definitionsForType($field['type']);
        }

        return $definitions;
    }

    private function redirectToConditions(
        Workflow $workflow,
        WorkflowVersion $version,
        WorkflowRule $rule
    ): RedirectResponse {
        return redirect()->route(
            'workflows.versions.rules.conditions.index',
            [$workflow, $version, $rule]
        );
    }
}
