<?php

namespace App\Http\Requests;

use App\Models\LookupCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->can('updateProfile', $user);
    }

    public function rules(): array
    {
        $genderCategoryId = LookupCategory::query()
            ->where('category_code', 'GENDER')
            ->where('is_active', true)
            ->value('id');

        return [
            'phone_number' => ['required', 'string', 'max:30'],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],

            'gender_id' => [
                'nullable',
                'integer',
                Rule::exists('lookup_values', 'id')
                    ->where('category_id', $genderCategoryId)
                    ->where('is_active', true),
            ],

            'profile_photo' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:2048',
            ],

            'country_id' => [
                'required',
                'integer',
                Rule::exists('countries', 'id'),
            ],

            'region_id' => [
                'required',
                'integer',
                Rule::exists('regions', 'id')
                    ->where('country_id', $this->input('country_id')),
            ],

            'city_id' => [
                'required',
                'integer',
                Rule::exists('cities', 'id')
                    ->where('region_id', $this->input('region_id')),
            ],

            'township_id' => [
                'required',
                'integer',
                Rule::exists('townships', 'id')
                    ->where('city_id', $this->input('city_id')),
            ],

            'ward_id' => [
                'required',
                'integer',
                Rule::exists('wards', 'id')
                    ->where('township_id', $this->input('township_id')),
            ],

            'street_id' => [
                'required',
                'integer',
                Rule::exists('streets', 'id')
                    ->where('ward_id', $this->input('ward_id')),
            ],

            'building_number' => [
                'required',
                'string',
                'max:50',
            ],
        ];
    }
}
