<?php

namespace App\Support\Workflow;

final class WorkflowMigration100PreflightPlanner
{
    private const PRIORITY = [
        'invalid_workflow_version' => 'BLOCKED — INVALID WORKFLOW VERSION',
        'missing_schema_pin' => 'BLOCKED — MISSING SCHEMA PIN',
        'invalid_schema' => 'BLOCKED — INVALID SCHEMA',
        'invalid_route' => 'BLOCKED — INVALID ROUTE',
        'invalid_step_order' => 'BLOCKED — INVALID STEP ORDER',
        'invalid_rule_condition' => 'BLOCKED — INVALID RULE/CONDITION',
        'invalid_approver_configuration' => 'BLOCKED — INVALID APPROVER CONFIGURATION',
        'requires_data_audit' => 'REQUIRES DATA AUDIT',
    ];

    public function classification(array $findings): string
    {
        foreach (array_keys(self::PRIORITY) as $category) {
            foreach ($findings as $finding) {
                if (($finding['category'] ?? null) === $category) {
                    return self::PRIORITY[$category];
                }
            }
        }

        return 'ELIGIBLE FOR NEW SUBMISSIONS';
    }

    public function categoryForPublishIssue(string $message): string
    {
        $message = strtolower($message);

        if (str_contains($message, 'step') && str_contains($message, 'order')) {
            return 'invalid_step_order';
        }
        if (str_contains($message, 'schema') || str_contains($message, 'form')) {
            return 'invalid_schema';
        }
        if (
            str_contains($message, 'rule')
            || str_contains($message, 'condition')
            || str_contains($message, 'operator')
        ) {
            return 'invalid_rule_condition';
        }
        if (str_contains($message, 'route')) {
            return 'invalid_route';
        }
        if (
            str_contains($message, 'assignee')
            || str_contains($message, 'approver')
            || str_contains($message, 'role')
            || str_contains($message, 'eligible')
        ) {
            return 'invalid_approver_configuration';
        }
        if (str_contains($message, 'step')) {
            return 'invalid_step_order';
        }

        return 'invalid_workflow_version';
    }

    public function assignmentFinding(
        bool $dataAvailable,
        bool $eligibleApproverFound,
        string $reason
    ): ?array {
        if (! $dataAvailable) {
            return [
                'category' => 'requires_data_audit',
                'reason' => $reason,
            ];
        }
        if (! $eligibleApproverFound) {
            return [
                'category' => 'invalid_approver_configuration',
                'reason' => $reason,
            ];
        }

        return null;
    }
}
