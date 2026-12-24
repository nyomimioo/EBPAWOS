<?php

namespace App\Services;

use App\Models\Position;
use App\Models\Request as EmployeeRequest;
use App\Models\RequestFormField;
use App\Models\RequestFormSchemaVersion;
use App\Models\RequestType;
use App\Models\User;
use App\Support\RequestForms\ComputedFieldCalculatorRegistry;
use App\Support\RequestForms\RequestFormDynamicOptionSource;
use App\Support\RequestForms\RequestFormFieldTypes;
use Closure;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RequestFormSchemaSubmissionValidator
{
    public function __construct(
        private readonly ComputedFieldCalculatorRegistry $calculatorRegistry
    ) {}

    public function publishedVersionFor(RequestType $requestType): ?RequestFormSchemaVersion
    {
        return RequestFormSchemaVersion::query()
            ->where('status', RequestFormSchemaVersion::STATUS_PUBLISHED)
            ->whereHas('schema', fn ($query) => $query->where(
                'request_type_id',
                $requestType->id
            ))
            ->with('fields.options')
            ->orderByDesc('version_number')
            ->first();
    }

    public function publishedVersionByIdForRequest(
        int $versionId,
        EmployeeRequest $request
    ): ?RequestFormSchemaVersion {
        return RequestFormSchemaVersion::query()
            ->whereKey($versionId)
            ->where('status', RequestFormSchemaVersion::STATUS_PUBLISHED)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', $request->submitted_at)
            ->whereHas('schema', fn ($query) => $query->where(
                'request_type_id',
                $request->request_type_id
            ))
            ->with('fields.options')
            ->first();
    }

    public function inputFields(RequestFormSchemaVersion $version): Collection
    {
        $version->loadMissing('fields.options');

        return $version->fields
            ->filter(fn (RequestFormField $field): bool => $field->source === 'INPUT')
            ->keyBy('field_key');
    }

    public function isUsable(RequestFormSchemaVersion $version): bool
    {
        $fields = $this->inputFields($version);

        if ($fields->isEmpty()) {
            return false;
        }

        $dateInputFieldKeys = $fields
            ->filter(fn (RequestFormField $field): bool => $field->field_type === 'date')
            ->pluck('field_key')
            ->all();

        return $version->fields->every(function (RequestFormField $field) use ($dateInputFieldKeys, $version): bool {
            if (
                ! in_array($field->field_type, RequestFormFieldTypes::values(), true)
                || ! in_array($field->source, ['INPUT', 'COMPUTED'], true)
            ) {
                return false;
            }

            if ($field->source === 'COMPUTED') {
                return $this->calculatorRegistry->supports((string) $field->calculator_key)
                    && $this->calculatorRegistry->configurationIsValid(
                        (string) $field->calculator_key,
                        $field->validation_config ?? [],
                        $dateInputFieldKeys
                    );
            }

            $configuration = $field->validation_config ?? [];
            if (RequestFormDynamicOptionSource::hasConfiguration($configuration)) {
                if ($field->options->isNotEmpty()) {
                    return false;
                }
                if (RequestFormDynamicOptionSource::isDepartmentField($field)) {
                    return true;
                }
                if (! RequestFormDynamicOptionSource::isDepartmentPositionField($field)) {
                    return false;
                }

                $parentField = $version->fields->firstWhere(
                    'field_key',
                    RequestFormDynamicOptionSource::POSITION_PARENT_FIELD
                );

                return $parentField
                    && RequestFormDynamicOptionSource::isDepartmentField($parentField);
            }

            return $field->source !== 'INPUT'
                || ! in_array($field->field_type, ['select', 'radio'], true)
                || $field->options->contains(
                    fn ($option): bool => $option->is_active
                );
        });
    }

    public function rulesFor(
        RequestFormSchemaVersion $version,
        ?User $requester = null,
        array $requestData = []
    ): array {
        if (! $this->isUsable($version)) {
            return ['request_data' => ['required', 'array']];
        }

        $fields = $this->inputFields($version);
        $hasRequiredField = $fields->contains(
            fn (RequestFormField $field): bool => $field->is_required
        );
        $rules = [
            'request_data' => [$hasRequiredField ? 'required' : 'nullable', 'array'],
        ];

        foreach ($fields as $key => $field) {
            $presence = $field->is_required ? 'required' : 'nullable';
            $rules["request_data.$key"] = $this->rulesForField(
                $field,
                $presence,
                $requester,
                $requestData
            );
        }

        return $rules;
    }

    public function rulesForField(
        RequestFormField $field,
        ?string $presence = null,
        ?User $requester = null,
        array $requestData = []
    ): array {
        $presence ??= $field->is_required ? 'required' : 'nullable';
        $config = $field->validation_config ?? [];

        if (RequestFormDynamicOptionSource::isDepartmentField($field)) {
            $rules = [
                $presence,
                'integer',
                Rule::exists('departments', 'id')->where('is_active', true),
            ];
            if ($requester?->department_id !== null) {
                $rules[] = Rule::notIn([(int) $requester->department_id]);
            }

            return $rules;
        }

        if (RequestFormDynamicOptionSource::isDepartmentPositionField($field)) {
            $positionExists = Rule::exists('positions', 'id')
                ->where('is_active', true);
            if (array_key_exists(
                RequestFormDynamicOptionSource::POSITION_PARENT_FIELD,
                $requestData
            )) {
                $departmentId = filter_var(
                    $requestData[RequestFormDynamicOptionSource::POSITION_PARENT_FIELD],
                    FILTER_VALIDATE_INT
                );
                $positionExists->where(
                    'department_id',
                    $departmentId === false ? -1 : $departmentId
                );
            }

            return [
                $presence,
                'integer',
                $positionExists,
            ];
        }

        return match ($field->field_type) {
            'text', 'textarea' => array_merge(
                [$presence, 'string'],
                $this->textLengthRules($config)
            ),
            'email' => [$presence, 'string', 'email', 'max:255'],
            'integer' => [$presence, 'integer', $this->numericValueRule($field, true)],
            'decimal' => [$presence, 'numeric', $this->numericValueRule($field, false)],
            'date' => [
                $presence,
                'date_format:Y-m-d',
                $this->dateTimeRangeRule($field, 'Y-m-d'),
            ],
            'time' => [
                $presence,
                'date_format:H:i',
                $this->dateTimeRangeRule($field, 'H:i'),
            ],
            'select', 'radio' => [
                $presence,
                'string',
                Rule::in($field->options->where('is_active', true)
                    ->pluck('option_value')
                    ->all()),
            ],
            'checkbox' => $field->is_required
                ? ['required', 'accepted']
                : [$presence, 'boolean'],
            default => ['prohibited'],
        };
    }

    public function addUnexpectedFieldErrors(
        ValidatorContract $validator,
        RequestFormSchemaVersion $version,
        mixed $requestData
    ): void {
        if (! is_array($requestData)) {
            return;
        }

        $fields = $version->fields->keyBy('field_key');
        foreach (array_keys($requestData) as $key) {
            $errorKey = 'request_data.'.(string) $key;
            $field = is_string($key) ? $fields->get($key) : null;

            if (! $field) {
                $validator->errors()->add(
                    $errorKey,
                    'This field is not available in the Published form for the selected Request Type.'
                );

                continue;
            }

            if ($field->source !== 'INPUT') {
                $validator->errors()->add(
                    $errorKey,
                    'Computed fields cannot be supplied when submitting a request.'
                );
            }
        }
    }

    public function addDynamicOptionErrors(
        ValidatorContract $validator,
        RequestFormSchemaVersion $version,
        mixed $requestData
    ): void {
        if (! is_array($requestData)) {
            return;
        }

        foreach ($this->inputFields($version) as $key => $field) {
            if (! RequestFormDynamicOptionSource::isDepartmentPositionField($field)) {
                continue;
            }

            $positionId = filter_var($requestData[$key] ?? null, FILTER_VALIDATE_INT);
            if ($positionId === false || $positionId === null) {
                continue;
            }

            $departmentId = filter_var(
                $requestData[RequestFormDynamicOptionSource::POSITION_PARENT_FIELD] ?? null,
                FILTER_VALIDATE_INT
            );
            $belongsToSubmittedDepartment = $departmentId !== false
                && $departmentId !== null
                && Position::query()
                    ->whereKey($positionId)
                    ->where('department_id', $departmentId)
                    ->where('is_active', true)
                    ->whereHas('department', fn ($query) => $query->where('is_active', true))
                    ->exists();

            if (! $belongsToSubmittedDepartment) {
                $validator->errors()->add(
                    "request_data.$key",
                    'Select an active position that belongs to the selected department.'
                );
            }
        }
    }

    public function validateRequestData(
        RequestFormSchemaVersion $version,
        mixed $requestData,
        ?User $requester = null
    ): array {
        if (! $this->isUsable($version)) {
            throw ValidationException::withMessages([
                'request_type_id' => 'This Request Type does not have a usable Published request form.',
            ]);
        }

        $validator = Validator::make(
            ['request_data' => $requestData],
            $this->rulesFor($version, $requester, is_array($requestData) ? $requestData : [])
        );
        $validator->after(fn (ValidatorContract $validator) => $this->addUnexpectedFieldErrors(
            $validator,
            $version,
            $requestData
        ));
        $validator->after(fn (ValidatorContract $validator) => $this->addDynamicOptionErrors(
            $validator,
            $version,
            $requestData
        ));

        $validated = $validator->validate();

        return $validated['request_data'] ?? [];
    }

    private function textLengthRules(array $config): array
    {
        $rules = [];
        foreach (['min_length' => 'min', 'max_length' => 'max'] as $key => $rule) {
            if (isset($config[$key])) {
                $rules[] = $rule.':'.(int) $config[$key];
            }
        }

        return $rules;
    }

    private function numericValueRule(RequestFormField $field, bool $integer): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($field, $integer): void {
            $number = $this->parseNumericValue($value, $integer);
            if ($number === null) {
                $fail("The {$field->label} must be a finite number within the supported precision limits.");

                return;
            }

            $config = $field->validation_config ?? [];
            foreach (['minimum', 'maximum'] as $key) {
                if (! isset($config[$key])) {
                    continue;
                }

                $bound = $this->parseNumericValue($config[$key], false);
                if ($bound === null) {
                    $fail("The configured {$field->label} limits are invalid.");

                    return;
                }

                $comparison = $this->compareNumericValues($number, $bound);
                if (($key === 'minimum' && $comparison < 0) || ($key === 'maximum' && $comparison > 0)) {
                    $fail($key === 'minimum'
                        ? "The {$field->label} must be at least {$config[$key]}."
                        : "The {$field->label} must be no more than {$config[$key]}.");

                    return;
                }
            }
        };
    }

    private function dateTimeRangeRule(RequestFormField $field, string $format): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($field, $format): void {
            if (! is_string($value) || ! $this->matchesDateTimeFormat($value, $format)) {
                return;
            }

            $config = $field->validation_config ?? [];
            if (isset($config['minimum']) && strcmp($value, (string) $config['minimum']) < 0) {
                $fail("The {$field->label} must be on or after {$config['minimum']}.");
            } elseif (isset($config['maximum']) && strcmp($value, (string) $config['maximum']) > 0) {
                $fail("The {$field->label} must be on or before {$config['maximum']}.");
            }
        };
    }

    private function matchesDateTimeFormat(string $value, string $format): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('!'.$format, $value);

        return $parsed !== false && $parsed->format($format) === $value;
    }

    private function parseNumericValue(mixed $value, bool $integer): ?array
    {
        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return null;
        }
        if (is_float($value) && ! is_finite($value)) {
            return null;
        }

        $text = (string) $value;
        if (! preg_match('/\A(-?)(\d+)(?:\.(\d+))?\z/', $text, $matches)) {
            return null;
        }

        $fraction = $matches[3] ?? '';
        $maxIntegerDigits = min(
            30,
            max(1, (int) config('request_form_schemas.numeric.max_integer_digits', 15))
        );
        $maxDecimalPlaces = min(
            20,
            max(0, (int) config('request_form_schemas.numeric.max_decimal_places', 10))
        );
        $integerDigits = strlen(ltrim($matches[2], '0'));

        if (
            max(1, $integerDigits) > $maxIntegerDigits
            || strlen($fraction) > $maxDecimalPlaces
            || ($integer && $fraction !== '')
        ) {
            return null;
        }

        $whole = ltrim($matches[2], '0');
        $whole = $whole === '' ? '0' : $whole;
        $fraction = rtrim($fraction, '0');
        $negative = $matches[1] === '-' && ($whole !== '0' || $fraction !== '');

        return [$negative, $whole, $fraction];
    }

    private function compareNumericValues(array $left, array $right): int
    {
        if ($left[0] !== $right[0]) {
            return $left[0] ? -1 : 1;
        }

        $comparison = strlen($left[1]) <=> strlen($right[1]);
        if ($comparison === 0) {
            $comparison = strcmp($left[1], $right[1]) <=> 0;
        }
        if ($comparison === 0) {
            $scale = max(strlen($left[2]), strlen($right[2]));
            $comparison = strcmp(
                str_pad($left[2], $scale, '0'),
                str_pad($right[2], $scale, '0')
            ) <=> 0;
        }

        return $left[0] ? -$comparison : $comparison;
    }
}
