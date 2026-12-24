<?php

namespace App\Services;

use App\Models\Request as EmployeeRequest;
use App\Models\User;
use App\Support\RequestForms\RequestFormDynamicOptionSource;
use App\Support\Workflow\WorkflowConditionFieldRegistry;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class RequestResubmissionSchemaResolver
{
    public function __construct(
        private readonly RequestFormSchemaSubmissionValidator $schemaValidator,
        private readonly WorkflowConditionFieldRegistry $legacyFieldRegistry
    ) {}

    public function resolve(EmployeeRequest $request): array
    {
        if ($request->request_form_schema_version_id !== null) {
            $version = $this->schemaValidator->publishedVersionByIdForRequest(
                (int) $request->request_form_schema_version_id,
                $request
            );

            if (! $version || ! $this->schemaValidator->isUsable($version)) {
                return $this->unavailable();
            }

            $fields = $this->schemaValidator->inputFields($version);
            if (! $this->storedKeysAreSupported($request->request_data, $fields->keys()->all())) {
                return $this->unavailable();
            }

            return [
                'mode' => 'pinned',
                'message' => null,
                'version' => $version,
                'legacy_fields' => [],
                'fields' => $fields->map(function ($field) use ($request): array {
                    $options = RequestFormDynamicOptionSource::isDepartmentField($field)
                        ? RequestFormDynamicOptionSource::departmentsExcluding(
                            $request->user?->department_id === null
                                ? null
                                : (int) $request->user->department_id
                        )->map(fn ($department) => [
                            'value' => (string) $department->id,
                            'label' => $department->department_name,
                        ])->all()
                        : $field->options
                            ->where('is_active', true)
                            ->map(fn ($option) => [
                                'value' => $option->option_value,
                                'label' => $option->label,
                            ])
                            ->values()
                            ->all();

                    return [
                        'label' => $field->label,
                        'field_type' => $field->field_type,
                        'is_required' => (bool) $field->is_required,
                        'validation_config' => $field->validation_config ?? [],
                        'options' => $options,
                    ];
                })->all(),
            ];
        }

        $requestTypeName = $request->requestType?->type_name ?? '';
        $legacyFields = $this->legacyFieldRegistry->getFieldsForRequestType($requestTypeName);
        $storedData = $request->request_data;

        if (
            $legacyFields === []
            || ! is_array($storedData ?? [])
            || ! $this->storedKeysAreSupported($storedData ?? [], array_keys($legacyFields))
        ) {
            return $this->unavailable();
        }

        $fields = [];
        foreach ($legacyFields as $key => $field) {
            $fields[$key] = [
                'label' => $field['label'],
                'field_type' => match ($field['type']) {
                    'date' => 'date',
                    'time' => 'time',
                    'integer' => 'integer',
                    'decimal' => 'decimal',
                    default => 'text',
                },
                'is_required' => false,
                'validation_config' => [],
                'options' => [],
            ];
        }

        return [
            'mode' => 'legacy',
            'message' => null,
            'version' => null,
            'legacy_fields' => $legacyFields,
            'fields' => $fields,
        ];
    }

    public function rulesFor(
        array $resolution,
        ?User $requester = null,
        array $requestData = []
    ): array {
        if ($resolution['mode'] === 'pinned') {
            return $this->schemaValidator->rulesFor(
                $resolution['version'],
                $requester,
                $requestData
            );
        }

        $rules = ['request_data' => ['nullable', 'array']];
        foreach ($resolution['legacy_fields'] ?? [] as $key => $field) {
            $rules["request_data.$key"] = match ($field['type']) {
                'date' => ['nullable', 'date_format:Y-m-d'],
                'time' => ['nullable', 'date_format:H:i'],
                'integer' => ['nullable', 'integer'],
                'decimal' => ['nullable', 'numeric'],
                default => ['nullable', 'string'],
            };
        }

        return $rules;
    }

    public function addUnexpectedFieldErrors(
        ValidatorContract $validator,
        array $resolution,
        mixed $requestData
    ): void {
        if (! is_array($requestData)) {
            return;
        }

        if ($resolution['mode'] === 'pinned') {
            $this->schemaValidator->addUnexpectedFieldErrors(
                $validator,
                $resolution['version'],
                $requestData
            );

            return;
        }

        $legacyFields = $resolution['legacy_fields'] ?? [];
        foreach (array_keys($requestData) as $key) {
            if (! is_string($key) || ! array_key_exists($key, $legacyFields)) {
                $validator->errors()->add(
                    'request_data.'.(string) $key,
                    'This field cannot be safely resubmitted for this legacy request.'
                );
            }
        }
    }

    public function addDynamicOptionErrors(
        ValidatorContract $validator,
        array $resolution,
        mixed $requestData
    ): void {
        if ($resolution['mode'] === 'pinned') {
            $this->schemaValidator->addDynamicOptionErrors(
                $validator,
                $resolution['version'],
                $requestData
            );
        }
    }

    public function validateRequestData(
        array $resolution,
        mixed $requestData,
        ?User $requester = null
    ): array {
        if ($resolution['mode'] === 'pinned') {
            return $this->schemaValidator->validateRequestData(
                $resolution['version'],
                $requestData,
                $requester
            );
        }

        if ($resolution['mode'] !== 'legacy') {
            throw ValidationException::withMessages([
                'request' => $resolution['message']
                    ?? 'This request cannot be safely resubmitted. Contact an administrator.',
            ]);
        }

        $validator = Validator::make(
            ['request_data' => $requestData],
            $this->rulesFor($resolution)
        );
        $validator->after(fn (ValidatorContract $validator) => $this->addUnexpectedFieldErrors(
            $validator,
            $resolution,
            $requestData
        ));

        $validated = $validator->validate();

        return $validated['request_data'] ?? [];
    }

    private function storedKeysAreSupported(mixed $data, array $keys): bool
    {
        if (! is_array($data ?? [])) {
            return false;
        }

        foreach ($data ?? [] as $key => $value) {
            if (
                ! is_string($key)
                || ! in_array($key, $keys, true)
                || (! is_scalar($value) && $value !== null)
            ) {
                return false;
            }
        }

        return true;
    }

    private function unavailable(): array
    {
        return [
            'mode' => 'unavailable',
            'message' => 'This returned request cannot be safely resubmitted because its original form cannot be reconstructed. Contact an administrator.',
            'version' => null,
            'legacy_fields' => [],
            'fields' => [],
        ];
    }
}
