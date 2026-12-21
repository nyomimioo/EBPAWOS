<?php

namespace Tests\Unit;

use App\Support\Workflow\WorkflowMigration100PreflightPlanner;
use PHPUnit\Framework\TestCase;

class WorkflowMigration100PreflightPlannerTest extends TestCase
{
    public function test_it_classifies_each_readiness_blocker_and_eligible_workflow(): void
    {
        $planner = new WorkflowMigration100PreflightPlanner;

        $expected = [
            'invalid_workflow_version' => 'BLOCKED — INVALID WORKFLOW VERSION',
            'missing_schema_pin' => 'BLOCKED — MISSING SCHEMA PIN',
            'invalid_schema' => 'BLOCKED — INVALID SCHEMA',
            'invalid_route' => 'BLOCKED — INVALID ROUTE',
            'invalid_step_order' => 'BLOCKED — INVALID STEP ORDER',
            'invalid_rule_condition' => 'BLOCKED — INVALID RULE/CONDITION',
            'invalid_approver_configuration' => 'BLOCKED — INVALID APPROVER CONFIGURATION',
            'requires_data_audit' => 'REQUIRES DATA AUDIT',
        ];

        foreach ($expected as $category => $classification) {
            self::assertSame(
                $classification,
                $planner->classification([['category' => $category]])
            );
        }

        self::assertSame(
            'ELIGIBLE FOR NEW SUBMISSIONS',
            $planner->classification([])
        );
    }

    public function test_blockers_take_precedence_over_unverified_approver_availability(): void
    {
        $planner = new WorkflowMigration100PreflightPlanner;

        self::assertSame(
            'BLOCKED — INVALID ROUTE',
            $planner->classification([
                ['category' => 'requires_data_audit'],
                ['category' => 'invalid_route'],
            ])
        );
    }

    public function test_publication_readiness_issues_map_to_requested_categories(): void
    {
        $planner = new WorkflowMigration100PreflightPlanner;

        self::assertSame(
            'invalid_route',
            $planner->categoryForPublishIssue(
                'Exactly one active default Approval Route is required before publishing.'
            )
        );
        self::assertSame(
            'invalid_route',
            $planner->categoryForPublishIssue(
                'Active Approval Route must contain at least one Workflow Step.'
            )
        );
        self::assertSame(
            'invalid_step_order',
            $planner->categoryForPublishIssue(
                'Steps for Approval Route must be ordered continuously from 1.'
            )
        );
        self::assertSame(
            'invalid_step_order',
            $planner->categoryForPublishIssue(
                'Workflow Step has a non-positive route_step_order.'
            )
        );
        self::assertSame(
            'invalid_rule_condition',
            $planner->categoryForPublishIssue(
                'Active rule contains an invalid condition.'
            )
        );
        self::assertSame(
            'invalid_rule_condition',
            $planner->categoryForPublishIssue(
                'Active rule must target an active Approval Route in this Workflow Version.'
            )
        );
        self::assertSame(
            'invalid_rule_condition',
            $planner->categoryForPublishIssue(
                'Condition Group order is not continuous.'
            )
        );
        self::assertSame(
            'invalid_approver_configuration',
            $planner->categoryForPublishIssue(
                'The approval step assignee role is inactive or unavailable.'
            )
        );
        self::assertSame(
            'invalid_schema',
            $planner->categoryForPublishIssue(
                'Select a usable Published Form Schema Version.'
            )
        );
    }

    public function test_schema_pin_and_unavailable_assignment_findings_are_not_reported_as_eligible(): void
    {
        $planner = new WorkflowMigration100PreflightPlanner;

        self::assertSame(
            'BLOCKED — MISSING SCHEMA PIN',
            $planner->classification([['category' => 'missing_schema_pin']])
        );
        self::assertSame(
            'REQUIRES DATA AUDIT',
            $planner->classification([['category' => 'requires_data_audit']])
        );

        $unavailable = $planner->assignmentFinding(
            false,
            false,
            'Primary/Acting assignment schema is unavailable.'
        );
        self::assertSame(
            'REQUIRES DATA AUDIT',
            $planner->classification([$unavailable])
        );
        self::assertNull($planner->assignmentFinding(true, true, ''));
    }
}
