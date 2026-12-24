<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\RequestFormField;
use App\Models\RequestFormFieldOption;
use App\Models\RequestFormSchema;
use App\Models\RequestFormSchemaVersion;
use App\Models\RequestType;
use App\Models\User;
use App\Support\RequestForms\ComputedFieldCalculatorRegistry;
use App\Support\RequestForms\RequestFormDynamicOptionSource;
use App\Support\RequestForms\RequestFormFieldTypes;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RequestFormSchemaService
{
    public function __construct(
        private readonly ComputedFieldCalculatorRegistry $calculatorRegistry
    ) {}

    public function versionsFor(RequestType $requestType): Collection
    {
        return RequestFormSchemaVersion::query()
            ->whereHas('schema', fn ($query) => $query->where('request_type_id', $requestType->id))
            ->with(['fields.options'])
            ->orderByDesc('version_number')
            ->get();
    }

    public function createDraft(
        RequestType $requestType,
        User $actor,
        string $ipAddress
    ): RequestFormSchemaVersion {
        return DB::transaction(function () use ($requestType, $actor, $ipAddress) {
            $requestType = RequestType::query()
                ->lockForUpdate()
                ->findOrFail($requestType->id);

            $schema = RequestFormSchema::query()
                ->where('request_type_id', $requestType->id)
                ->lockForUpdate()
                ->first();

            if (! $schema) {
                $schema = RequestFormSchema::create([
                    'request_type_id' => $requestType->id,
                ]);
            }

            $schema = RequestFormSchema::query()
                ->lockForUpdate()
                ->findOrFail($schema->id);

            if ($schema->versions()->where('status', RequestFormSchemaVersion::STATUS_DRAFT)->exists()) {
                throw ValidationException::withMessages([
                    'schema' => 'A Draft schema version already exists for this Request Type.',
                ]);
            }

            $latestVersionNumber = (int) $schema->versions()->max('version_number');
            $draft = $schema->versions()->create([
                'version_number' => $latestVersionNumber + 1,
                'created_by' => $actor->id,
            ]);

            $published = $schema->currentPublishedVersion();
            if ($published) {
                foreach ($published->fields()->with('options')->get() as $publishedField) {
                    $draftField = $draft->fields()->create($publishedField->only([
                        'field_key',
                        'label',
                        'field_type',
                        'sort_order',
                        'is_required',
                        'is_conditionable',
                        'source',
                        'calculator_key',
                        'validation_config',
                    ]));

                    foreach ($publishedField->options as $option) {
                        $draftField->options()->create($option->only([
                            'option_value',
                            'label',
                            'sort_order',
                            'is_active',
                        ]));
                    }
                }
            }

            $this->writeAuditLog(
                $actor,
                'REQUEST_FORM_SCHEMA_DRAFT_CREATED',
                "Draft schema version {$draft->version_number} created for {$requestType->type_name}.",
                $draft,
                $ipAddress
            );

            return $draft->load('fields.options');
        });
    }

    public function saveField(
        RequestFormSchemaVersion $version,
        array $data,
        User $actor,
        string $ipAddress,
        ?RequestFormField $field = null
    ): RequestFormField {
        return DB::transaction(function () use ($version, $data, $actor, $ipAddress, $field) {
            $version = RequestFormSchemaVersion::query()
                ->lockForUpdate()
                ->findOrFail($version->id);
            $this->assertDraft($version);

            if ($field && (int) $field->request_form_schema_version_id !== (int) $version->id) {
                abort(404);
            }

            $normalized = $this->normalizeFieldData($data);
            $options = $normalized['options'];
            unset($normalized['options']);
            if ($field) {
                $field = RequestFormField::query()
                    ->where('request_form_schema_version_id', $version->id)
                    ->lockForUpdate()
                    ->findOrFail($field->id);
                $normalized['sort_order'] = $field->sort_order;
                $field->update($normalized);
                $field->options()->delete();
            } else {
                $normalized['sort_order'] = (int) $version->fields()->max('sort_order') + 1;
                $field = $version->fields()->create($normalized);
            }

            foreach ($options as $index => $option) {
                $field->options()->create([
                    'option_value' => $option['value'],
                    'label' => $option['label'],
                    'sort_order' => $index + 1,
                    'is_active' => true,
                ]);
            }

            $this->writeAuditLog(
                $actor,
                $field->wasRecentlyCreated ? 'REQUEST_FORM_FIELD_CREATED' : 'REQUEST_FORM_FIELD_UPDATED',
                "Field {$field->field_key} saved in schema version {$version->version_number}.",
                $field,
                $ipAddress
            );

            return $field->load('options');
        });
    }

    public function deleteField(
        RequestFormSchemaVersion $version,
        RequestFormField $field,
        User $actor,
        string $ipAddress
    ): void {
        DB::transaction(function () use ($version, $field, $actor, $ipAddress) {
            $version = RequestFormSchemaVersion::query()
                ->lockForUpdate()
                ->findOrFail($version->id);
            $this->assertDraft($version);

            $field = RequestFormField::query()
                ->where('request_form_schema_version_id', $version->id)
                ->lockForUpdate()
                ->findOrFail($field->id);

            $fieldKey = $field->field_key;
            $field->options()->delete();
            $field->delete();
            $this->reindexFields($version);

            $this->writeAuditLog(
                $actor,
                'REQUEST_FORM_FIELD_DELETED',
                "Field {$fieldKey} deleted from schema version {$version->version_number}.",
                $version,
                $ipAddress
            );
        });
    }

    public function reorderFields(
        RequestFormSchemaVersion $version,
        array $fieldIds,
        User $actor,
        string $ipAddress
    ): void {
        DB::transaction(function () use ($version, $fieldIds, $actor, $ipAddress) {
            $version = RequestFormSchemaVersion::query()
                ->lockForUpdate()
                ->findOrFail($version->id);
            $this->assertDraft($version);

            $ids = array_map('intval', $fieldIds);
            $existingIds = $version->fields()->pluck('id')->map(fn ($id) => (int) $id)->all();

            if (
                count($ids) !== count(array_unique($ids))
                || count($ids) !== count($existingIds)
                || array_diff($ids, $existingIds) !== []
                || array_diff($existingIds, $ids) !== []
            ) {
                throw ValidationException::withMessages([
                    'field_ids' => 'The submitted order must contain every field in this Draft exactly once.',
                ]);
            }

            $fields = $version->fields()->get()->keyBy('id');
            $offset = (int) $fields->max('sort_order') + count($ids) + 1;

            foreach ($ids as $index => $id) {
                $fields[$id]->update(['sort_order' => $offset + $index]);
            }
            foreach ($ids as $index => $id) {
                $fields[$id]->update(['sort_order' => $index + 1]);
            }

            $this->writeAuditLog(
                $actor,
                'REQUEST_FORM_FIELDS_REORDERED',
                "Fields reordered in schema version {$version->version_number}.",
                $version,
                $ipAddress
            );
        });
    }

    public function publish(
        RequestFormSchemaVersion $version,
        User $actor,
        string $ipAddress
    ): RequestFormSchemaVersion {
        return DB::transaction(function () use ($version, $actor, $ipAddress) {
            $version = RequestFormSchemaVersion::query()
                ->lockForUpdate()
                ->with('fields.options', 'schema.requestType')
                ->findOrFail($version->id);
            $this->assertDraft($version);

            $fields = $version->fields;
            if ($fields->isEmpty()) {
                throw ValidationException::withMessages([
                    'schema' => 'Add at least one field before publishing this schema.',
                ]);
            }

            $dateInputFieldKeys = $fields
                ->filter(fn (RequestFormField $field): bool => $field->source === 'INPUT' && $field->field_type === 'date'
                )
                ->pluck('field_key')
                ->all();
            $fieldKeys = [];
            foreach ($fields as $field) {
                if (isset($fieldKeys[$field->field_key])) {
                    throw ValidationException::withMessages([
                        'fields' => "Field key {$field->field_key} is duplicated in this schema.",
                    ]);
                }
                $fieldKeys[$field->field_key] = true;

                $normalized = $this->normalizeFieldData([
                    ...$field->only([
                        'field_key',
                        'label',
                        'field_type',
                        'is_required',
                        'is_conditionable',
                        'source',
                        'calculator_key',
                        'validation_config',
                    ]),
                    'options' => $field->options->map(fn (RequestFormFieldOption $option) => [
                        'value' => $option->option_value,
                        'label' => $option->label,
                    ])->all(),
                ]);

                if (
                    $normalized['source'] === 'COMPUTED'
                    && (
                        ! $this->calculatorRegistry->supports($normalized['calculator_key'])
                        || ! $this->calculatorRegistry->configurationIsValid(
                            $normalized['calculator_key'],
                            $normalized['validation_config'] ?? [],
                            $dateInputFieldKeys
                        )
                    )
                ) {
                    throw ValidationException::withMessages([
                        'fields' => "Computed field {$field->field_key} has an unavailable calculator or invalid Date field configuration.",
                    ]);
                }
            }

            // This conditional write is the only application path that changes Draft to Published.
            $updated = RequestFormSchemaVersion::query()
                ->whereKey($version->id)
                ->where('status', RequestFormSchemaVersion::STATUS_DRAFT)
                ->update([
                    'status' => RequestFormSchemaVersion::STATUS_PUBLISHED,
                    'published_by' => $actor->id,
                    'published_at' => now(),
                    'updated_at' => now(),
                ]);
            if ($updated !== 1) {
                throw ValidationException::withMessages([
                    'schema' => 'This schema version is no longer a Draft and cannot be published.',
                ]);
            }

            $this->writeAuditLog(
                $actor,
                'REQUEST_FORM_SCHEMA_PUBLISHED',
                "Schema version {$version->version_number} published for {$version->schema->requestType->type_name}.",
                $version,
                $ipAddress
            );

            return $version->refresh()->load('fields.options');
        });
    }

    private function normalizeFieldData(array $data): array
    {
        $fieldKey = trim((string) ($data['field_key'] ?? ''));
        $label = trim((string) ($data['label'] ?? ''));
        $fieldType = (string) ($data['field_type'] ?? '');
        $source = (string) ($data['source'] ?? 'INPUT');
        $config = $data['validation_config'] ?? [];
        $options = $data['options'] ?? [];

        if (! preg_match('/\A[a-z][a-z0-9_]{0,79}\z/', $fieldKey)) {
            throw ValidationException::withMessages([
                'field_key' => 'Use a lowercase key beginning with a letter and containing only letters, numbers, and underscores.',
            ]);
        }

        if ($label === '' || mb_strlen($label) > 150) {
            throw ValidationException::withMessages([
                'label' => 'A field label of 1 to 150 characters is required.',
            ]);
        }

        if (! in_array($fieldType, RequestFormFieldTypes::values(), true)) {
            throw ValidationException::withMessages([
                'field_type' => 'Choose a supported field type.',
            ]);
        }

        if (! in_array($source, ['INPUT', 'COMPUTED'], true)) {
            throw ValidationException::withMessages([
                'source' => 'Choose Input or Computed as the field source.',
            ]);
        }

        $isRequired = filter_var($data['is_required'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $isConditionable = filter_var($data['is_conditionable'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if (! is_array($config) || ! is_array($options)) {
            throw ValidationException::withMessages([
                'validation_config' => 'Validation settings and options must be structured lists.',
            ]);
        }
        $config = array_filter($config, fn ($value) => $value !== null && $value !== '');
        $options = array_values($options);
        if (RequestFormDynamicOptionSource::hasConfiguration($config)) {
            $dataSource = (string) ($config['data_source'] ?? '');
            $dynamicConfiguration = RequestFormDynamicOptionSource::configurationFor($dataSource);

            if (
                $source !== 'INPUT'
                || $fieldType !== 'select'
                || $dynamicConfiguration === null
                || $options !== []
                || array_diff(array_keys($config), array_keys($dynamicConfiguration)) !== []
                || array_diff_assoc($config, $dynamicConfiguration) !== []
            ) {
                throw ValidationException::withMessages([
                    'validation_config.data_source' => 'Choose a supported dynamic source for an Input Dropdown and do not configure manual options.',
                ]);
            }

            $config = $dynamicConfiguration;
            if (
                $dataSource === RequestFormDynamicOptionSource::DEPARTMENT_POSITIONS
                && $fieldKey !== RequestFormDynamicOptionSource::POSITION_FIELD_KEY
            ) {
                throw ValidationException::withMessages([
                    'field_key' => 'The Department Positions source is reserved for the requested_position_id field.',
                ]);
            }
        }

        if ($source === 'COMPUTED') {
            $calculatorKey = (string) ($data['calculator_key'] ?? '');
            if (! preg_match('/\A[a-z][a-z0-9_]{0,99}\z/', $calculatorKey)) {
                throw ValidationException::withMessages([
                    'calculator_key' => 'A computed field requires a valid calculator key; executable expressions are not accepted.',
                ]);
            }
            $validComputedConfig = $calculatorKey === ComputedFieldCalculatorRegistry::DATE_DURATION_DAYS
                && $fieldType === 'integer'
                && array_diff(array_keys($config), ['start_field', 'end_field']) === []
                && count($config) === 2
                && is_string($config['start_field'] ?? null)
                && is_string($config['end_field'] ?? null)
                && preg_match('/\A[a-z][a-z0-9_]{0,79}\z/', $config['start_field'])
                && preg_match('/\A[a-z][a-z0-9_]{0,79}\z/', $config['end_field'])
                && $config['start_field'] !== $config['end_field'];

            if (
                $isRequired
                || $options !== []
                || ($config !== [] && ! $validComputedConfig)
                || ($calculatorKey === ComputedFieldCalculatorRegistry::DATE_DURATION_DAYS
                    && ! $validComputedConfig)
            ) {
                throw ValidationException::withMessages([
                    'source' => 'Computed fields cannot be required or define options. Date duration fields require two distinct Date input field keys.',
                ]);
            }
        } else {
            $calculatorKey = null;
            $this->validateInputConfiguration($fieldType, $config, $options);
        }

        $normalizedOptions = [];
        $seenValues = [];
        foreach ($options as $index => $option) {
            if (! is_array($option)) {
                throw ValidationException::withMessages([
                    "options.$index" => 'Each choice option must include a value and label.',
                ]);
            }

            $value = trim((string) ($option['value'] ?? ''));
            $optionLabel = trim((string) ($option['label'] ?? ''));
            $comparisonValue = strtolower($value);

            if ($value === '' || mb_strlen($value) > 100 || $optionLabel === '' || mb_strlen($optionLabel) > 150) {
                throw ValidationException::withMessages([
                    "options.$index" => 'Dropdown option values and labels are required and must fit their length limits.',
                ]);
            }
            if (isset($seenValues[$comparisonValue])) {
                throw ValidationException::withMessages([
                    "options.$index.value" => 'Dropdown option values must be unique.',
                ]);
            }

            $seenValues[$comparisonValue] = true;
            $normalizedOptions[] = [
                'value' => $value,
                'label' => $optionLabel,
            ];
        }

        return [
            'field_key' => $fieldKey,
            'label' => $label,
            'field_type' => $fieldType,
            'is_required' => $isRequired,
            'is_conditionable' => $isConditionable,
            'source' => $source,
            'calculator_key' => $calculatorKey,
            'validation_config' => $config === [] ? null : $config,
            'options' => $normalizedOptions,
        ];
    }

    private function validateInputConfiguration(string $fieldType, array $config, array $options): void
    {
        $dataSource = (string) ($config['data_source'] ?? '');
        if (in_array($dataSource, [
            RequestFormDynamicOptionSource::DEPARTMENTS,
            RequestFormDynamicOptionSource::DEPARTMENT_POSITIONS,
        ], true)) {
            if (
                $fieldType !== 'select'
                || $config !== RequestFormDynamicOptionSource::configurationFor($dataSource)
                || $options !== []
            ) {
                throw ValidationException::withMessages([
                    'validation_config.data_source' => $dataSource === RequestFormDynamicOptionSource::DEPARTMENTS
                        ? 'The Departments source requires an Input Dropdown with automatic Department ID and name mappings.'
                        : 'The Department Positions source requires the requested_department_id parent and automatic Position ID and name mappings.',
                ]);
            }

            return;
        }

        $allowedKeys = match ($fieldType) {
            'text', 'textarea' => ['min_length', 'max_length'],
            'integer', 'decimal', 'date', 'time' => ['minimum', 'maximum'],
            default => [],
        };

        if (array_diff(array_keys($config), $allowedKeys) !== []) {
            throw ValidationException::withMessages([
                'validation_config' => 'The validation settings are not supported for this field type.',
            ]);
        }

        $isChoiceField = in_array($fieldType, ['select', 'radio'], true);
        if ($isChoiceField && $options === []) {
            throw ValidationException::withMessages([
                'options' => 'Add at least one option to a choice field.',
            ]);
        }
        if (! $isChoiceField && $options !== []) {
            throw ValidationException::withMessages([
                'options' => 'Only dropdown and radio fields can have options.',
            ]);
        }

        if (in_array($fieldType, ['text', 'textarea'], true)) {
            foreach (['min_length', 'max_length'] as $key) {
                if (isset($config[$key]) && (filter_var($config[$key], FILTER_VALIDATE_INT) === false || (int) $config[$key] < 0)) {
                    throw ValidationException::withMessages([
                        "validation_config.$key" => 'Text length limits must be non-negative whole numbers.',
                    ]);
                }
            }
            if (isset($config['max_length']) && (int) $config['max_length'] > 5000) {
                throw ValidationException::withMessages([
                    'validation_config.max_length' => 'Maximum text length cannot exceed 5000 characters.',
                ]);
            }
            if (
                isset($config['min_length'], $config['max_length'])
                && (int) $config['min_length'] > (int) $config['max_length']
            ) {
                throw ValidationException::withMessages([
                    'validation_config.max_length' => 'Maximum text length must not be less than minimum length.',
                ]);
            }
        }

        if (in_array($fieldType, ['integer', 'decimal'], true)) {
            foreach (['minimum', 'maximum'] as $key) {
                if (
                    isset($config[$key])
                    && ! $this->isValidNumericBound(
                        $config[$key],
                        $fieldType === 'integer'
                    )
                ) {
                    throw ValidationException::withMessages([
                        "validation_config.$key" => 'Use a finite decimal value within the configured precision limits.',
                    ]);
                }
            }
            if (
                isset($config['minimum'], $config['maximum'])
                && $this->compareNumericBounds(
                    (string) $config['minimum'],
                    (string) $config['maximum']
                ) > 0
            ) {
                throw ValidationException::withMessages([
                    'validation_config.maximum' => 'Maximum must not be less than minimum.',
                ]);
            }
        }

        if (in_array($fieldType, ['date', 'time'], true)) {
            $format = $fieldType === 'date' ? '!Y-m-d' : '!H:i';
            $expected = $fieldType === 'date' ? 'Y-m-d' : 'H:i';
            foreach (['minimum', 'maximum'] as $key) {
                if (isset($config[$key])) {
                    $parsed = \DateTimeImmutable::createFromFormat($format, (string) $config[$key]);
                    if (! $parsed || $parsed->format($expected) !== $config[$key]) {
                        throw ValidationException::withMessages([
                            "validation_config.$key" => "Use the {$expected} format for this field limit.",
                        ]);
                    }
                }
            }
            if (
                isset($config['minimum'], $config['maximum'])
                && strcmp((string) $config['minimum'], (string) $config['maximum']) > 0
            ) {
                throw ValidationException::withMessages([
                    'validation_config.maximum' => 'Maximum must not be earlier than minimum.',
                ]);
            }
        }
    }

    private function isValidNumericBound(mixed $value, bool $wholeNumber): bool
    {
        $maxIntegerDigits = min(
            30,
            max(1, (int) config('request_form_schemas.numeric.max_integer_digits', 15))
        );
        $maxDecimalPlaces = min(
            20,
            max(0, (int) config('request_form_schemas.numeric.max_decimal_places', 10))
        );
        $decimalPattern = $maxDecimalPlaces > 0
            ? '(?:\.\d{1,'.$maxDecimalPlaces.'})?'
            : '';
        $pattern = '/\A-?\d{1,'.$maxIntegerDigits.'}'.$decimalPattern.'\z/';
        $value = (string) $value;

        if (! preg_match($pattern, $value)) {
            return false;
        }

        if ($wholeNumber && str_contains($value, '.')) {
            [, $fraction] = explode('.', $value, 2);

            return trim($fraction, '0') === '';
        }

        return true;
    }

    private function compareNumericBounds(string $left, string $right): int
    {
        [$leftNegative, $leftInteger, $leftFraction] = $this->numericParts($left);
        [$rightNegative, $rightInteger, $rightFraction] = $this->numericParts($right);

        if ($leftNegative !== $rightNegative) {
            return $leftNegative ? -1 : 1;
        }

        $integerComparison = strlen($leftInteger) <=> strlen($rightInteger);
        if ($integerComparison === 0) {
            $integerComparison = strcmp($leftInteger, $rightInteger) <=> 0;
        }
        if ($integerComparison === 0) {
            $fractionLength = max(strlen($leftFraction), strlen($rightFraction));
            $integerComparison = strcmp(
                str_pad($leftFraction, $fractionLength, '0'),
                str_pad($rightFraction, $fractionLength, '0')
            ) <=> 0;
        }

        return $leftNegative ? -$integerComparison : $integerComparison;
    }

    private function numericParts(string $value): array
    {
        $negative = str_starts_with($value, '-');
        $magnitude = $negative ? substr($value, 1) : $value;
        [$integer, $fraction] = array_pad(explode('.', $magnitude, 2), 2, '');
        $integer = ltrim($integer, '0') ?: '0';
        $fraction = rtrim($fraction, '0');
        $isZero = $integer === '0' && $fraction === '';

        return [$negative && ! $isZero, $integer, $fraction];
    }

    private function reindexFields(RequestFormSchemaVersion $version): void
    {
        $fields = $version->fields()->get();
        $offset = (int) $fields->max('sort_order') + $fields->count() + 1;

        foreach ($fields->values() as $index => $field) {
            $field->update(['sort_order' => $offset + $index]);
        }
        foreach ($fields->values() as $index => $field) {
            $field->update(['sort_order' => $index + 1]);
        }
    }

    private function assertDraft(RequestFormSchemaVersion $version): void
    {
        if (! $version->isDraft()) {
            throw ValidationException::withMessages([
                'schema' => 'Published schema versions are immutable.',
            ]);
        }
    }

    private function writeAuditLog(
        User $actor,
        string $action,
        string $description,
        object $target,
        string $ipAddress
    ): void {
        AuditLog::create([
            'user_id' => $actor->id,
            'action' => $action,
            'module' => 'REQUEST_FORM_SCHEMA',
            'description' => $description,
            'target_type' => $target::class,
            'target_id' => $target->id,
            'ip_address' => $ipAddress,
        ]);
    }
}
