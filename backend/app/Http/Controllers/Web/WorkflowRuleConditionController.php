<?php

namespace App\Http\Controllers\Web;

use App\Contracts\WorkflowRuleConditionServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflow\StoreWorkflowRuleConditionRequest;
use App\Http\Requests\Workflow\UpdateWorkflowRuleConditionRequest;
use App\Http\Requests\Workflow\ReorderWorkflowRuleConditionsRequest;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use App\Models\WorkflowRule;
use App\Models\WorkflowRuleCondition;
use App\Support\Workflow\WorkflowConditionFieldRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class WorkflowRuleConditionController extends Controller
{
    public function __construct(
        protected WorkflowRuleConditionServiceInterface $conditionService,
        protected WorkflowConditionFieldRegistry $fieldRegistry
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

        return view('workflow-rule-conditions.index', [
            'workflow' => $workflow,
            'version' => $version,
            'rule' => $rule,
            'conditions' => $this->conditionService->getConditions($rule->id),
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
        $fields = $this->getFields($workflow);

        return view('workflow-rule-conditions.create', [
            'workflow' => $workflow,
            'version' => $version,
            'rule' => $rule,
            'fields' => $fields,
            'operatorOptions' => $this->getOperatorOptions($fields),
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
            ->with('success', 'Condition created successfully.');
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
        $fields = $this->getFields($workflow);

        return view('workflow-rule-conditions.edit', [
            'workflow' => $workflow,
            'version' => $version,
            'rule' => $rule,
            'condition' => $condition,
            'fields' => $fields,
            'operatorOptions' => $this->getOperatorOptions($fields),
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
            ->with('success', 'Condition updated successfully.');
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
            ->with('success', 'Condition deleted successfully.');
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
            ->with('success', 'Condition order updated successfully.');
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

    private function getFields(Workflow $workflow): array
    {
        return $this->fieldRegistry->getFieldsForRequestType(
            $workflow->requestType->type_name
        );
    }

    private function getOperatorOptions(array $fields): array
    {
        $options = [];

        foreach ($fields as $fieldKey => $field) {
            $options[$fieldKey] = $this->fieldRegistry->getOperatorsForType(
                $field['type']
            );
        }

        return $options;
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
