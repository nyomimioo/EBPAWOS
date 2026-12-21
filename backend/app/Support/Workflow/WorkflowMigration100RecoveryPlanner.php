<?php

namespace App\Support\Workflow;

use DateTimeImmutable;
use Exception;

final class WorkflowMigration100RecoveryPlanner
{
    public function schemaPinDecision(
        ?int $requestTypeId,
        ?int $existingPinId,
        array $requests,
        array $schemaVersions
    ): array {
        if ($requestTypeId === null) {
            return $this->unpinned('workflow_request_type_missing');
        }
        if ($existingPinId !== null) {
            $reason = $this->schemaVersionProblem(
                $existingPinId,
                $requestTypeId,
                $schemaVersions
            );
            if ($reason !== null) {
                return $this->unpinned($reason);
            }
        }
        if ($requests === []) {
            if ($existingPinId === null) {
                return $this->unpinned('no_workflow_instances');
            }

            return [
                'schema_version_id' => $existingPinId,
                'reason' => 'existing_valid_pin',
                'safe' => true,
            ];
        }

        $requestPinIds = [];
        foreach ($requests as $request) {
            if (! ($request['request_exists'] ?? true)) {
                return $this->unpinned('missing_request_record');
            }

            if (
                ! array_key_exists('request_type_id', $request)
                || $request['request_type_id'] === null
            ) {
                return $this->unpinned('request_type_id_missing');
            }
            if ((int) $request['request_type_id'] !== $requestTypeId) {
                return $this->unpinned('request_type_mismatch');
            }

            if (
                ! array_key_exists('request_form_schema_version_id', $request)
                || $request['request_form_schema_version_id'] === null
            ) {
                return $this->unpinned('missing_request_schema_pin');
            }

            $requestPinIds[] = (int) $request['request_form_schema_version_id'];
        }

        $pinIds = array_values(array_unique($requestPinIds));
        if (count($pinIds) !== 1) {
            return $this->unpinned('conflicting_request_schema_pins');
        }

        $requestSchemaVersionId = $pinIds[0];
        if ($existingPinId !== null && $existingPinId !== $requestSchemaVersionId) {
            return $this->unpinned('existing_pin_conflicts_with_request');
        }

        $schemaVersionId = $existingPinId ?? $requestSchemaVersionId;
        $reason = $this->schemaVersionProblem(
            $schemaVersionId,
            $requestTypeId,
            $schemaVersions
        );
        if ($reason !== null) {
            return $this->unpinned($reason);
        }

        $publishedAt = $this->timestamp(
            $schemaVersions[$schemaVersionId]['published_at'] ?? null
        );
        if ($publishedAt === null) {
            return $this->unpinned('schema_publication_time_missing');
        }
        foreach ($requests as $request) {
            $submittedAt = $this->timestamp($request['submitted_at'] ?? null);
            if ($submittedAt === null) {
                return $this->unpinned('request_submission_timestamp_missing');
            }
            if ($submittedAt < $publishedAt) {
                return $this->unpinned('schema_published_after_submission');
            }
        }

        return [
            'schema_version_id' => $schemaVersionId,
            'reason' => $existingPinId === null
                ? 'unambiguous_request_pins'
                : 'existing_valid_pin',
            'safe' => true,
        ];
    }

    public function routePlan(
        int $workflowVersionId,
        array $routes,
        array $steps,
        array $rules
    ): array {
        $errors = [];
        $routeById = [];
        $legacyRoutes = [];
        $defaultRoutes = [];

        foreach ($routes as $route) {
            $routeId = (int) $route['id'];
            if ((int) $route['workflow_version_id'] !== $workflowVersionId) {
                $errors[] = "Approval Route {$routeId} belongs to another Workflow Version.";
            }
            $routeKey = trim((string) ($route['route_key'] ?? ''));
            $routeName = trim((string) ($route['route_name'] ?? ''));
            if (
                $routeKey === ''
                || strlen($routeKey) > 80
                || $routeName === ''
                || strlen($routeName) > 150
            ) {
                $errors[] = "Approval Route {$routeId} has an invalid key or name.";
            }
            $routeById[$routeId] = $route;

            if (($route['route_key'] ?? null) === 'legacy_default') {
                $legacyRoutes[] = $route;
            }
            if ($this->isTrue($route['is_default'] ?? false)
                && $this->isTrue($route['is_active'] ?? false)) {
                $defaultRoutes[] = $route;
            }
        }

        if (count($legacyRoutes) > 1) {
            $errors[] = 'More than one legacy_default route exists for the Workflow Version.';
        }
        if ($legacyRoutes !== []) {
            $legacy = $legacyRoutes[0];
            if (
                (int) $legacy['workflow_version_id'] !== $workflowVersionId
                || ($legacy['route_name'] ?? null) !== 'Default Route'
                || ! $this->isTrue($legacy['is_default'] ?? false)
                || ! $this->isTrue($legacy['is_active'] ?? false)
            ) {
                $errors[] = 'The existing legacy_default route has conflicting definition data.';
            }
        }

        if ($routes === []) {
            $defaultRouteId = null;
        } elseif (count($defaultRoutes) !== 1) {
            $defaultRouteId = null;
            $errors[] = 'Existing routes do not have exactly one active default route.';
        } else {
            $defaultRouteId = (int) $defaultRoutes[0]['id'];
        }

        $stepUpdates = [];
        $routeOrders = [];
        foreach ($steps as $step) {
            $stepId = (int) $step['id'];
            $stepOrder = (int) ($step['step_order'] ?? 0);
            if ($stepOrder <= 0) {
                $errors[] = "Workflow Step {$stepId} has a non-positive legacy step_order.";
                continue;
            }

            $routeId = $step['approval_route_id'] === null
                ? $defaultRouteId
                : (int) $step['approval_route_id'];
            if ($routeId === null) {
                if ($routes !== []) {
                    $errors[] = "Workflow Step {$stepId} has no route and no usable default route.";
                }
                continue;
            }

            $route = $routeById[$routeId] ?? null;
            if (
                ! $route
                || (int) $route['workflow_version_id'] !== $workflowVersionId
                || ! $this->isTrue($route['is_active'] ?? false)
            ) {
                $errors[] = "Workflow Step {$stepId} references a missing, inactive, or cross-version route.";
                continue;
            }

            $routeOrder = $step['route_step_order'] === null
                ? $stepOrder
                : (int) $step['route_step_order'];
            if ($routeOrder <= 0) {
                $errors[] = "Workflow Step {$stepId} has a non-positive route_step_order.";
                continue;
            }
            if (isset($routeOrders[$routeId][$routeOrder])) {
                $errors[] = "Route {$routeId} has duplicate route_step_order {$routeOrder}.";
                continue;
            }
            $routeOrders[$routeId][$routeOrder] = true;

            if (
                $step['approval_route_id'] === null
                || $step['route_step_order'] === null
            ) {
                $stepUpdates[] = [
                    'id' => $stepId,
                    'approval_route_id' => $routeId,
                    'route_step_order' => $routeOrder,
                ];
            }
        }

        foreach ($routeOrders as $routeId => $orders) {
            $orders = array_keys($orders);
            sort($orders);
            foreach ($orders as $index => $order) {
                if ($order !== $index + 1) {
                    $errors[] = "Route {$routeId} has non-contiguous route_step_order values.";
                    break;
                }
            }
        }

        $ruleUpdates = [];
        foreach ($rules as $rule) {
            $ruleId = (int) $rule['id'];
            if ($rule['target_approval_route_id'] === null) {
                if ($defaultRouteId === null) {
                    continue;
                }
                $ruleUpdates[] = [
                    'id' => $ruleId,
                    'target_approval_route_id' => $defaultRouteId,
                ];
                continue;
            }

            $routeId = (int) $rule['target_approval_route_id'];
            $route = $routeById[$routeId] ?? null;
            if (
                ! $route
                || (int) $route['workflow_version_id'] !== $workflowVersionId
                || ! $this->isTrue($route['is_active'] ?? false)
            ) {
                $errors[] = "Workflow Rule {$ruleId} references a missing, inactive, or cross-version route.";
            }
        }

        return [
            'create_legacy_default' => $routes === [],
            'default_route_id' => $defaultRouteId,
            'step_updates' => $stepUpdates,
            'rule_updates' => $ruleUpdates,
            'errors' => array_values(array_unique($errors)),
        ];
    }

    public function conditionGroupPlan(
        int $workflowRuleId,
        array $groups,
        array $conditions
    ): array {
        $errors = [];
        $groupsById = [];
        $orders = [];

        foreach ($groups as $group) {
            $groupId = (int) $group['id'];
            if ((int) $group['workflow_rule_id'] !== $workflowRuleId) {
                $errors[] = "Condition Group {$groupId} belongs to another Workflow Rule.";
            }
            $order = (int) ($group['group_order'] ?? 0);
            if ($order <= 0 || isset($orders[$order])) {
                $errors[] = "Workflow Rule {$workflowRuleId} has conflicting Condition Group ordering.";
            }
            $orders[$order] = true;
            $groupsById[$groupId] = $group;
        }

        $groupOrders = array_keys($orders);
        sort($groupOrders);
        foreach ($groupOrders as $index => $order) {
            if ($order !== $index + 1) {
                $errors[] = "Workflow Rule {$workflowRuleId} has non-contiguous Condition Group ordering.";
                break;
            }
        }

        if ($conditions === []) {
            return [
                'create_group_order' => null,
                'group_id' => null,
                'condition_updates' => [],
                'errors' => $groups === []
                    ? $errors
                    : array_values(array_unique([
                        ...$errors,
                        "Workflow Rule {$workflowRuleId} has Condition Groups without conditions.",
                    ])),
            ];
        }

        $assignedIds = [];
        $hasUnassigned = false;
        foreach ($conditions as $condition) {
            if ((int) $condition['workflow_rule_id'] !== $workflowRuleId) {
                $errors[] = 'Condition query contains a different Workflow Rule.';
            }
            if (($condition['condition_group_id'] ?? null) === null) {
                $hasUnassigned = true;
                continue;
            }

            $groupId = (int) $condition['condition_group_id'];
            if (! isset($groupsById[$groupId])) {
                $errors[] = "Condition {$condition['id']} references a missing or cross-rule group.";
                continue;
            }
            $assignedIds[$groupId] = true;
        }

        if ($errors !== []) {
            return [
                'create_group_order' => null,
                'group_id' => null,
                'condition_updates' => [],
                'errors' => array_values(array_unique($errors)),
            ];
        }

        if (! $hasUnassigned) {
            return [
                'create_group_order' => null,
                'group_id' => null,
                'condition_updates' => [],
                'errors' => [],
            ];
        }

        if ($assignedIds !== []) {
            if (count($assignedIds) !== 1) {
                $errors[] = "Workflow Rule {$workflowRuleId} has partially assigned conditions across multiple groups.";
            } else {
                $errors[] = "Workflow Rule {$workflowRuleId} has a mixed assigned/unassigned Condition Group state.";
            }

            return [
                'create_group_order' => null,
                'group_id' => null,
                'condition_updates' => [],
                'errors' => $errors,
            ];
        }

        if ($groups === []) {
            return [
                'create_group_order' => 1,
                'group_id' => null,
                'condition_updates' => [],
                'errors' => [],
            ];
        }

        if (
            count($groups) !== 1
            || (int) $groups[0]['group_order'] !== 1
        ) {
            return [
                'create_group_order' => null,
                'group_id' => null,
                'condition_updates' => [],
                'errors' => [
                    "Workflow Rule {$workflowRuleId} has existing unassociated groups; the migration cannot infer their condition membership.",
                ],
            ];
        }

        $groupId = (int) $groups[0]['id'];

        return [
            'create_group_order' => null,
            'group_id' => $groupId,
            'condition_updates' => array_map(
                static fn (array $condition): int => (int) $condition['id'],
                $conditions
            ),
            'errors' => [],
        ];
    }

    public function indexDisposition(
        array $indexes,
        string $expectedName,
        array $expectedColumns,
        bool $expectedUnique
    ): string {
        foreach ($indexes as $index) {
            if (($index['name'] ?? null) === $expectedName) {
                if (
                    ($index['columns'] ?? []) !== $expectedColumns
                    || (bool) ($index['unique'] ?? false) !== $expectedUnique
                    || ! $this->isBtree($index['type'] ?? null)
                    || (bool) ($index['has_prefix'] ?? false)
                    || (bool) ($index['partial'] ?? false)
                    || (bool) ($index['descending'] ?? false)
                ) {
                    throw new \RuntimeException(
                        "Existing index {$expectedName} has an incompatible definition."
                    );
                }

                return 'present';
            }
        }

        foreach ($indexes as $index) {
            if (
                ($index['columns'] ?? []) === $expectedColumns
                && (bool) ($index['unique'] ?? false) === $expectedUnique
                && $this->isBtree($index['type'] ?? null)
                && ! (bool) ($index['has_prefix'] ?? false)
                && ! (bool) ($index['partial'] ?? false)
                && ! (bool) ($index['descending'] ?? false)
            ) {
                return 'present';
            }
        }

        return 'create';
    }

    public function foreignKeyDisposition(
        array $foreignKeys,
        string $expectedName,
        array $columns,
        string $foreignTable,
        array $foreignColumns,
        string $onDelete,
        ?string $foreignSchema = null
    ): string {
        foreach ($foreignKeys as $foreignKey) {
            if (($foreignKey['name'] ?? null) !== $expectedName) {
                continue;
            }
            if (! $this->foreignKeyMatches(
                $foreignKey,
                $columns,
                $foreignTable,
                $foreignColumns,
                $onDelete,
                $foreignSchema
            )) {
                throw new \RuntimeException(
                    "Existing foreign key {$expectedName} has an incompatible definition."
                );
            }

            return 'present';
        }

        foreach ($foreignKeys as $foreignKey) {
            if ($this->foreignKeyMatches(
                $foreignKey,
                $columns,
                $foreignTable,
                $foreignColumns,
                $onDelete,
                $foreignSchema
            )) {
                return 'present';
            }
        }

        foreach ($foreignKeys as $foreignKey) {
            if (($foreignKey['columns'] ?? []) === $columns) {
                throw new \RuntimeException(
                    'An existing foreign key on '.implode(', ', $columns).' has an incompatible definition.'
                );
            }
        }

        return 'create';
    }

    private function schemaVersionProblem(
        int $schemaVersionId,
        int $requestTypeId,
        array $schemaVersions
    ): ?string {
        $schemaVersion = $schemaVersions[$schemaVersionId] ?? null;
        if ($schemaVersion === null) {
            return 'schema_version_missing';
        }
        if (strtoupper((string) ($schemaVersion['status'] ?? '')) !== 'PUBLISHED') {
            return 'schema_not_published';
        }
        if ((int) ($schemaVersion['request_type_id'] ?? 0) !== $requestTypeId) {
            return 'schema_request_type_mismatch';
        }
        if ($this->timestamp($schemaVersion['published_at'] ?? null) === null) {
            return 'schema_publication_time_missing';
        }

        return null;
    }

    private function timestamp(mixed $value): ?DateTimeImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (Exception) {
            return null;
        }
    }

    private function unpinned(string $reason): array
    {
        return [
            'schema_version_id' => null,
            'reason' => $reason,
            'safe' => false,
        ];
    }

    private function isTrue(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1';
    }

    private function isBtree(mixed $type): bool
    {
        return in_array(strtoupper((string) $type), ['BTREE', 'INDEX'], true);
    }

    private function foreignKeyMatches(
        array $foreignKey,
        array $columns,
        string $foreignTable,
        array $foreignColumns,
        string $onDelete,
        ?string $foreignSchema
    ): bool {
        return ($foreignKey['columns'] ?? []) === $columns
            && ($foreignKey['foreign_table'] ?? null) === $foreignTable
            && ($foreignKey['foreign_columns'] ?? []) === $foreignColumns
            && (
                $foreignSchema === null
                || (
                    isset($foreignKey['foreign_schema'])
                    && strcasecmp((string) $foreignKey['foreign_schema'], $foreignSchema) === 0
                )
            )
            && $this->normalizeAction($foreignKey['on_delete'] ?? null)
                === $this->normalizeAction($onDelete)
            && $this->normalizeAction($foreignKey['on_update'] ?? null)
                === $this->normalizeAction('NO ACTION');
    }

    private function normalizeAction(mixed $action): string
    {
        $action = strtoupper(str_replace('_', ' ', trim((string) $action)));

        if ($action === '' || $action === 'RESTRICT') {
            return 'NO ACTION';
        }

        return $action;
    }
}
