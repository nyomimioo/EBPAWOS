<?php

namespace App\Http\Requests;

use App\Models\RequestFormSchemaVersion;
use App\Models\RequestType;
use App\Services\RequestFormSchemaSubmissionValidator;
use App\Services\SystemSettingService;
use App\Services\WorkflowReleaseResolver;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRequestSubmissionRequest extends FormRequest
{
    private bool $requestTypeResolved = false;

    private ?RequestType $selectedRequestType = null;

    private bool $schemaVersionResolved = false;

    private ?RequestFormSchemaVersion $publishedSchemaVersion = null;

    public function authorize(): bool
    {
        return $this->user()?->can('requests.submit') ?? false;
    }

    public function rules(): array
    {
        $rules = $this->baseRules();
        $schemaVersion = $this->publishedSchemaVersion();

        if (
            ! $schemaVersion
            || ! app(RequestFormSchemaSubmissionValidator::class)->isUsable($schemaVersion)
        ) {
            return $rules;
        }

        return array_merge(
            $rules,
            app(RequestFormSchemaSubmissionValidator::class)->rulesFor(
                $schemaVersion,
                $this->user(),
                is_array($this->input('request_data'))
                    ? $this->input('request_data')
                    : []
            )
        );
    }

    protected function baseRules(): array
    {
        $rules = [
            'request_type_id' => [
                'required',
                'integer',
                Rule::exists('request_types', 'id')->where('is_active', true),
            ],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'request_data' => ['nullable', 'array'],
            'user_id' => ['prohibited'],
            'department_id' => ['prohibited'],
            'attachments' => ['prohibited'],
            'workflow_id' => ['prohibited'],
            'workflow_version_id' => ['prohibited'],
            'version_id' => ['prohibited'],
            'workflow_instance_id' => ['prohibited'],
            'workflow_rule_set_id' => ['prohibited'],
            'workflow_rule_id' => ['prohibited'],
            'target_workflow_version_id' => ['prohibited'],
            'approval_route_id' => ['prohibited'],
            'target_approval_route_id' => ['prohibited'],
            'route_id' => ['prohibited'],
            'workflow_step_id' => ['prohibited'],
            'approver_id' => ['prohibited'],
            'approver_ids' => ['prohibited'],
            'assigned_to' => ['prohibited'],
            'assigned_user_id' => ['prohibited'],
            'assigned_role_id' => ['prohibited'],
            'assignee_id' => ['prohibited'],
        ];
        foreach ([
            'schema_id',
            'schema_version_id',
            'request_form_schema_id',
            'request_form_schema_version_id',
            'field_id',
            'field_ids',
            'request_form_field_id',
            'option_id',
            'option_ids',
            'request_form_field_option_id',
        ] as $schemaIdentifier) {
            $rules[$schemaIdentifier] = ['prohibited'];
        }

        return $rules;
    }

    public function after(): array
    {
        return [
            function ($validator): void {
                $requestType = $this->selectedRequestType();
                if (! $requestType) {
                    return;
                }

                $selectedRole = app(\App\Services\SelectedRoleContext::class)
                    ->currentRole($this->user(), $this);
                if (
                    $selectedRole
                    && in_array($selectedRole->role_name, ['Department Manager', 'HR Officer'], true)
                    && $requestType->type_name !== 'Leave Request'
                ) {
                    $validator->errors()->add(
                        'request_type_id',
                        'Department Managers and HR Officers may submit only their own Leave Request.'
                    );
                }

                $schemaValidator = app(RequestFormSchemaSubmissionValidator::class);
                $schemaVersion = $this->publishedSchemaVersion();
                if (! $schemaVersion || ! $schemaValidator->isUsable($schemaVersion)) {
                    $validator->errors()->add(
                        'request_type_id',
                        'This Request Type does not have a usable Published request form. Contact an administrator.'
                    );

                    return;
                }

                if (! app(WorkflowReleaseResolver::class)
                    ->isReadyForNewSubmissions($requestType)) {
                    $validator->errors()->add(
                        'request_type_id',
                        'This Request Type does not have a usable active Published approval route.'
                    );

                    return;
                }

                $requestData = $this->input('request_data', []);
                if (! is_array($requestData)) {
                    return;
                }

                $schemaValidator->addUnexpectedFieldErrors(
                    $validator,
                    $schemaVersion,
                    $requestData
                );
                $schemaValidator->addDynamicOptionErrors(
                    $validator,
                    $schemaVersion,
                    $requestData
                );

                $this->validateLeaveDuration($validator, $requestType, $requestData);
            },
        ];
    }

    protected function validateLeaveDuration(
        ValidatorContract $validator,
        RequestType $requestType,
        array $requestData
    ): void {
        if ($requestType->type_name !== 'Leave Request') {
            return;
        }

        $startDate = $requestData['start_date'] ?? null;
        $endDate = $requestData['end_date'] ?? null;
        $start = is_string($startDate)
            ? \DateTimeImmutable::createFromFormat('!Y-m-d', $startDate)
            : false;
        $end = is_string($endDate)
            ? \DateTimeImmutable::createFromFormat('!Y-m-d', $endDate)
            : false;

        if (
            ! $start
            || ! $end
            || $start->format('Y-m-d') !== $startDate
            || $end->format('Y-m-d') !== $endDate
        ) {
            $validator->errors()->add(
                'request_data.start_date',
                'Enter valid Leave start and end dates.'
            );

            return;
        }

        if ($end < $start) {
            $validator->errors()->add(
                'request_data.end_date',
                'Leave end date cannot be earlier than start date.'
            );

            return;
        }

        $duration = $start->diff($end)->days + 1;
        $maximum = app(SystemSettingService::class)->readMaximumLeaveDurationDays();

        if ($duration > $maximum) {
            $validator->errors()->add(
                'request_data.end_date',
                "Requested Leave duration is {$duration} day(s); maximum allowed duration is {$maximum} day(s)."
            );
        }
    }

    public function publishedSchemaVersionId(): ?int
    {
        return $this->publishedSchemaVersion()?->id;
    }

    public function attributes(): array
    {
        $schemaVersion = $this->publishedSchemaVersion();
        if (! $schemaVersion) {
            return [];
        }

        return app(RequestFormSchemaSubmissionValidator::class)
            ->inputFields($schemaVersion)
            ->mapWithKeys(fn ($field, $key) => ["request_data.{$key}" => $field->label])
            ->all();
    }

    private function selectedRequestType(): ?RequestType
    {
        if ($this->requestTypeResolved) {
            return $this->selectedRequestType;
        }

        $this->requestTypeResolved = true;
        $requestTypeId = filter_var(
            $this->input('request_type_id'),
            FILTER_VALIDATE_INT
        );
        if ($requestTypeId === false) {
            return null;
        }

        $this->selectedRequestType = RequestType::query()
            ->where('is_active', true)
            ->find($requestTypeId);

        return $this->selectedRequestType;
    }

    private function publishedSchemaVersion(): ?RequestFormSchemaVersion
    {
        if ($this->schemaVersionResolved) {
            return $this->publishedSchemaVersion;
        }

        $this->schemaVersionResolved = true;
        $requestType = $this->selectedRequestType();
        if ($requestType) {
            $this->publishedSchemaVersion = app(WorkflowReleaseResolver::class)
                ->publishedFormSchemaVersionFor($requestType);
        }

        return $this->publishedSchemaVersion;
    }
}
