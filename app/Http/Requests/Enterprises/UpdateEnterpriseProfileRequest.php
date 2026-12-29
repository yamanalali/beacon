<?php

namespace App\Http\Requests\Enterprises;

use App\Enums\EnterpriseProgrammeStage;
use App\Enums\EnterpriseRegistrationStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEnterpriseProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        $enterprise = $this->route('enterprise');

        return $enterprise !== null && ($this->user()?->can('update', $enterprise) ?? false);
    }

    protected function prepareForValidation(): void
    {
        foreach (['registration_status', 'programme_stage', 'address_line'] as $field) {
            if ($this->input($field) === '') {
                $this->merge([$field => null]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'business_name' => ['required', 'string', 'max:255'],
            'sector' => ['nullable', 'string', 'max:255'],
            'location' => ['required', 'string', Rule::in(\App\Support\SyrianGovernorates::codes())],
            'founding_date' => ['nullable', 'date'],
            'employee_count' => ['nullable', 'integer', 'min:0'],
            'female_employee_count' => ['nullable', 'integer', 'min:0'],
            'male_employee_count' => ['nullable', 'integer', 'min:0'],
            'owner_name' => ['nullable', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:50', 'required_without:contact_email'],
            'contact_email' => ['nullable', 'email', 'max:255', 'required_without:contact_phone'],
            'address_line' => ['nullable', 'string', 'max:500'],
            'registration_status' => ['nullable', 'string', Rule::in(EnterpriseRegistrationStatus::values())],
            'initial_digital_readiness_note' => ['nullable', 'string'],
            'initial_financial_readiness_note' => ['nullable', 'string'],
            'programme_stage' => ['nullable', 'string', Rule::in(EnterpriseProgrammeStage::values())],
            'progress_summary' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'business_name.required' => ui('validation.business_name_required'),
            'location.required' => ui('validation.location_required'),
            'location.in' => ui('validation.location_in'),
            'contact_phone.required_without' => ui('validation.contact_phone_or_email'),
            'contact_email.required_without' => ui('validation.contact_phone_or_email'),
            'contact_email.email' => ui('validation.contact_email_invalid'),
            'registration_status.in' => 'اختر حالة تسجيل من القائمة.',
            'programme_stage.in' => 'اختر مرحلة البرنامج من القائمة.',
        ];
    }
}
