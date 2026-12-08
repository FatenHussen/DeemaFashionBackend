<?php

namespace App\Http\Requests\Admin\Vendor;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $cleared = [];

        foreach ([
            'owner_name',
            'owner_phone',
            'commercial_register',
            'contract_date',
            'contract_number',
            'contract_duration_months',
        ] as $field) {
            if ($this->exists($field) && $this->input($field) === '') {
                $cleared[$field] = null;
            }
        }

        if ($cleared !== []) {
            $this->merge($cleared);
        }

        if (! $this->vendorNameIsBlank()) {
            return;
        }

        $owner = trim((string) $this->input('owner_name', ''));
        if ($owner === '' && ! $this->exists('name')) {
            return;
        }

        $seed = $owner !== '' ? $owner : '—';
        $this->merge([
            'name' => ['ar' => $seed, 'en' => $seed],
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $vendorId = $this->route('vendor');
        if ($vendorId instanceof \App\Models\Vendor) {
            $vendorId = $vendorId->getKey();
        }

        return [
            'name.ar'              => 'nullable|string|max:255',
            'name.en'              => 'nullable|string|max:255',
            'description.ar'       => 'nullable|string',
            'description.en'       => 'nullable|string',

            'owner_name'           => 'nullable|string|max:255',
            'owner_phone'          => 'nullable|string|max:20',

            'commercial_register'  => 'nullable|string|max:100',
            'contract_date'        => 'nullable|date',
            'contract_number'      => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('vendors', 'contract_number')->ignore($vendorId),
            ],
            'contract_duration_months' => 'nullable|integer|min:1',
            'commission_rate'      => 'nullable|numeric|min:0|max:100',

            'logo'                 => 'nullable|image|mimes:jpeg,png,jpg,gif,webp',
            'cover_images'         => 'nullable|array',
            'cover_images.*'       => 'image|mimes:jpeg,png,jpg,gif,webp',

            'is_active'            => 'nullable|boolean',
        ];
    }

    private function vendorNameIsBlank(): bool
    {
        $name = $this->input('name');
        if (! is_array($name)) {
            return true;
        }

        return trim((string) ($name['ar'] ?? '')) === ''
            && trim((string) ($name['en'] ?? '')) === '';
    }

    public function attributes(): array
    {
        return [
            'name.ar' => 'اسم المتجر (عربي)',
            'name.en' => 'اسم المتجر (إنجليزي)',
            'owner_name' => 'اسم المالك',
            'owner_phone' => 'هاتف المالك',
            'address.ar' => 'العنوان (عربي)',
        ];
    }
}
