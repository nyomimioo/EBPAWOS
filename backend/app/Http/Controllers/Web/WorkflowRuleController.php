<?php

namespace App\Http\Controllers\Web;

use App\Contracts\WorkflowRuleServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflow\StoreWorkflowRuleRequest;
use App\Http\Requests\Workflow\UpdateWorkflowRuleRequest;
use App\Models\Workflow;
use App\Models\WorkflowRule;
use App\Models\WorkflowVersion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WorkflowRuleController extends Controller
{
    public function __construct(
        private WorkflowRuleServiceInterface $ruleService
    ) {}

    public function index(
        Workflow $workflow,
        WorkflowVersion $version
    ): View {
        $this->authorize('workflows.view');
        $this->ensureVersionBelongsToWorkflow($workflow, $version);

        return view('workflow-rules.index', [
            'workflow' => $workflow->load('requestType'),
            'version' => $version->load('status'),
            'rules' => $this->ruleService->getRules($version->id),
        ]);
    }

    public function create(
        Workflow $workflow,
        WorkflowVersion $version
    ): View {
        $this->authorize('workflows.update');
        $this->ensureVersionBelongsToWorkflow($workflow, $version);
        $this->ensureDraft($version);

        return view('workflow-rules.create', [
            'workflow' => $workflow,
            'version' => $version->load('status'),
        ]);
    }

    public function store(
        StoreWorkflowRuleRequest $request,
        Workflow $workflow,
        WorkflowVersion $version
    ): RedirectResponse {
        $this->ensureVersionBelongsToWorkflow($workflow, $version);

        $this->ruleService->createRule(
            $version,
            $request->safe()->only([
                'rule_name',
                'priority',
            ]),
            $request->user(),
            $request->ip()
        );

        return $this->redirectToRules($workflow, $version)
            ->with('success', 'Workflow rule created successfully.');
    }

    public function edit(
        Workflow $workflow,
        WorkflowVersion $version,
        WorkflowRule $rule
    ): View {
        $this->authorize('workflows.update');
        $this->ensureVersionBelongsToWorkflow($workflow, $version);
        $this->ensureRuleBelongsToVersion($version, $rule);
        $this->ensureDraft($version);

        return view('workflow-rules.edit', [
            'workflow' => $workflow,
            'version' => $version->load('status'),
            'rule' => $rule->load('conditions'),
        ]);
    }

    public function update(
        UpdateWorkflowRuleRequest $request,
        Workflow $workflow,
        WorkflowVersion $version,
        WorkflowRule $rule
    ): RedirectResponse {
        $this->ensureVersionBelongsToWorkflow($workflow, $version);
        $this->ensureRuleBelongsToVersion($version, $rule);

        $this->ruleService->updateRule(
            $version,
            $rule,
            $request->safe()->only([
                'rule_name',
                'priority',
            ]),
            $request->user(),
            $request->ip()
        );

        return $this->redirectToRules($workflow, $version)
            ->with('success', 'Workflow rule updated successfully.');
    }

    public function activate(
        Request $request,
        Workflow $workflow,
        WorkflowVersion $version,
        WorkflowRule $rule
    ): RedirectResponse {
        $this->authorize('workflows.update');
        $this->ensureVersionBelongsToWorkflow($workflow, $version);
        $this->ensureRuleBelongsToVersion($version, $rule);

        $this->ruleService->reactivateRule(
            $version,
            $rule,
            $request->user(),
            $request->ip()
        );

        return $this->redirectToRules($workflow, $version)
            ->with('success', 'Workflow rule activated successfully.');
    }

    public function deactivate(
        Request $request,
        Workflow $workflow,
        WorkflowVersion $version,
        WorkflowRule $rule
    ): RedirectResponse {
        $this->authorize('workflows.update');
        $this->ensureVersionBelongsToWorkflow($workflow, $version);
        $this->ensureRuleBelongsToVersion($version, $rule);

        $this->ruleService->deactivateRule(
            $version,
            $rule,
            $request->user(),
            $request->ip()
        );

        return $this->redirectToRules($workflow, $version)
            ->with('success', 'Workflow rule deactivated successfully.');
    }

    public function reactivate(
        Request $request,
        Workflow $workflow,
        WorkflowVersion $version,
        WorkflowRule $rule
    ): RedirectResponse {
        return $this->activate($request, $workflow, $version, $rule);
    }

    private function ensureVersionBelongsToWorkflow(
        Workflow $workflow,
        WorkflowVersion $version
    ): void {
        abort_unless($version->workflow_id === $workflow->id, 404);
    }

    private function ensureRuleBelongsToVersion(
        WorkflowVersion $version,
        WorkflowRule $rule
    ): void {
        abort_unless($rule->workflow_version_id === $version->id, 404);
    }

    private function ensureDraft(WorkflowVersion $version): void
    {
        abort_unless($version->status?->value_code === 'DRAFT', 403);
    }

    private function redirectToRules(
        Workflow $workflow,
        WorkflowVersion $version
    ): RedirectResponse {
        return redirect()->route('workflows.versions.rules.index', [
            'workflow' => $workflow,
            'version' => $version,
        ]);
    }
}
