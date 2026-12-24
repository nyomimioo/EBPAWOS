<?php

namespace App\Http\Requests;

use App\Models\RequestFormField;
use App\Models\RequestFormSchemaVersion;
use App\Support\RequestForms\RequestFormFieldTypes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveRequestFormFieldRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('request-types.update') ?? false;
    }

    public function rules(): array
    {
        $version = $this->route('schemaVersion');
        $field = $this->route('field');
        $versionId = $version instanceof RequestFormSchemaVersion ? $version->id : 0;
        $fieldId = $field instanceof RequestFormField ? $field->id : null;

        return [
            'field_key' => [
                'required',
                'string',
                'max:80',
                'regex:/\A[a-z][a-z0-9_]*\z/',
                Rule::unique('request_form_fields', 'field_key')
                    ->where('request_form_schema_version_id', $versionId)
                    ->ignore($fieldId),
            ],
            'label' => ['required', 'string', 'max:150'],
            'field_type' => [
                'required',
                Rule::in(RequestFormFieldTypes::values()),
            ],
            'source' => ['required', Rule::in(['INPUT', 'COMPUTED'])],
            'calculator_key' => ['nullable', 'string', 'max:100', 'regex:/\A[a-z][a-z0-9_]*\z/'],
            'is_required' => ['required', 'boolean'],
            'is_conditionable' => ['required', 'boolean'],
            'validation_config' => [
                'nullable',
                'array:min_length,max_length,minimum,maximum,start_field,end_field,data_source,parent_field,option_value,option_label',
            ],
            'validation_config.min_length' => ['nullable', 'integer', 'min:0'],
            'validation_config.max_length' => ['nullable', 'integer', 'min:0', 'max:5000'],
            'validation_config.minimum' => ['nullable', 'string', 'max:64'],
            'validation_config.maximum' => ['nullable', 'string', 'max:64'],
            'validation_config.start_field' => [
                'nullable',
                'string',
                'max:80',
                'regex:/\A[a-z][a-z0-9_]*\z/',
            ],
            'validation_config.end_field' => [
                'nullable',
                'string',
                'max:80',
                'regex:/\A[a-z][a-z0-9_]*\z/',
            ],
            'validation_config.data_source' => [
                'nullable',
                Rule::in(['departments', 'department_positions']),
            ],
            'validation_config.parent_field' => [
                'nullable',
                Rule::in(['requested_department_id']),
            ],
            'validation_config.option_value' => ['nullable', Rule::in(['id'])],
            'validation_config.option_label' => [
                'nullable',
                Rule::in(['department_name', 'position_name']),
            ],
            'options' => ['nullable', 'array'],
            'options.*' => ['required', 'array:value,label'],
            'options.*.value' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'options.*.label' => ['required', 'string', 'max:150'],
        ];
    }
}
