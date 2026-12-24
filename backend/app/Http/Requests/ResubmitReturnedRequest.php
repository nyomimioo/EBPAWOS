<?php

namespace App\Http\Requests;

use App\Models\Request as EmployeeRequest;
use App\Services\RequestFormSchemaSubmissionValidator;
use App\Services\RequestResubmissionSchemaResolver;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Validation\Rule;

class ResubmitReturnedRequest extends StoreRequestSubmissionRequest
{
    private bool $schemaResolutionLoaded = false;

    private array $schemaResolution = [];

    public function authorize(): bool
    {
        $request = $this->returnedRequest();

        return ($this->user()?->can('requests.resubmit') ?? false)
            && $request !== null
            && (int) $request->user_id === (int) $this->user()->id;
    }

    public function rules(): array
    {
        $rules = $this->baseRules();
        $request = $this->returnedRequest();
        $rules['request_type_id'] = [
            'required',
            'integer',
            Rule::in($request ? [(int) $request->request_type_id] : []),
        ];

        $resolution = $this->schemaResolution();
        if (in_array($resolution['mode'], ['pinned', 'legacy'], true)) {
            return array_merge(
                $rules,
                app(RequestResubmissionSchemaResolver::class)->rulesFor(
                    $resolution,
                    $this->user(),
                    is_array($this->input('request_data'))
                        ? $this->input('request_data')
                        : []
                )
            );
        }

        return $rules;
    }

    public function after(): array
    {
        return [
            function (ValidatorContract $validator): void {
                $request = $this->returnedRequest();
                if (! $request) {
                    $validator->errors()->add(
                        'request',
                        'This returned request is unavailable for resubmission.'
                    );

                    return;
                }

                $resolution = $this->schemaResolution();
                if ($resolution['mode'] === 'unavailable') {
                    $validator->errors()->add(
                        'request',
                        $resolution['message']
                    );

                    return;
                }

                $requestData = $this->input('request_data', []);
                if (! is_array($requestData)) {
                    return;
                }

                $schemaResolver = app(RequestResubmissionSchemaResolver::class);
                $schemaResolver->addUnexpectedFieldErrors($validator, $resolution, $requestData);
                $schemaResolver->addDynamicOptionErrors($validator, $resolution, $requestData);

                $requestType = $request->requestType;
                if ($requestType) {
                    $this->validateLeaveDuration($validator, $requestType, $requestData);
                }
            },
        ];
    }

    public function attributes(): array
    {
        $resolution = $this->schemaResolution();
        if ($resolution['mode'] === 'pinned') {
            return app(RequestFormSchemaSubmissionValidator::class)
                ->inputFields($resolution['version'])
                ->mapWithKeys(fn ($field, $key) => [
                    "request_data.{$key}" => $field->label,
                ])
                ->all();
        }

        $attributes = [];
        foreach ($resolution['legacy_fields'] ?? [] as $key => $field) {
            $attributes["request_data.{$key}"] = $field['label'];
        }

        return $attributes;
    }

    private function returnedRequest(): ?EmployeeRequest
    {
        $request = $this->route('employeeRequest');

        return $request instanceof EmployeeRequest ? $request : null;
    }

    private function schemaResolution(): array
    {
        if (! $this->schemaResolutionLoaded) {
            $this->schemaResolutionLoaded = true;
            $request = $this->returnedRequest();
            $this->schemaResolution = $request
                ? app(RequestResubmissionSchemaResolver::class)->resolve($request)
                : [
                    'mode' => 'unavailable',
                    'message' => 'This returned request is unavailable for resubmission.',
                    'version' => null,
                    'legacy_fields' => [],
                    'fields' => [],
                ];
        }

        return $this->schemaResolution;
    }
}
