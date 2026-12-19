<?php

namespace App\Http\Requests;

use App\Models\RequestType;
use App\Services\SystemSettingService;
use App\Support\Workflow\WorkflowConditionFieldRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRequestSubmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('requests.submit') ?? false;
    }

    public function rules(): array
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
        ];

        $requestType = RequestType::query()
            ->where('is_active', true)
            ->find($this->input('request_type_id'));

        if (! $requestType) {
            return $rules;
        }

        $fieldRegistry = new WorkflowConditionFieldRegistry;

        foreach ($fieldRegistry->getFieldsForRequestType($requestType->type_name) as $key => $field) {
            $rules["request_data.{$key}"] = match ($field['type']) {
                'integer' => ['nullable', 'integer'],
                'decimal' => ['nullable', 'numeric'],
                'date' => ['nullable', 'date_format:Y-m-d'],
                'time' => ['nullable', 'date_format:H:i'],
                default => ['nullable', 'string', 'max:255'],
            };
        }

        return $rules;
    }

    public function after(): array
    {
        return [
            function ($validator): void {
                $requestData = $this->input('request_data', []);

                if (! is_array($requestData)) {
                    return;
                }

                $requestType = RequestType::query()
                    ->where('is_active', true)
                    ->find($this->input('request_type_id'));

                if (! $requestType) {
                    return;
                }

                $fieldRegistry = new WorkflowConditionFieldRegistry;
                $allowedFields = array_keys(
                    $fieldRegistry->getFieldsForRequestType($requestType->type_name)
                );

                foreach (array_diff(array_keys($requestData), $allowedFields) as $field) {
                    $validator->errors()->add(
                        "request_data.{$field}",
                        'This field is not available for the selected Request Type.'
                    );
                }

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
            },
        ];
    }
}
