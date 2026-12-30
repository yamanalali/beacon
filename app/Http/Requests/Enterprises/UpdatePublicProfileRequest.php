<?php

namespace App\Http\Requests\Enterprises;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePublicProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        $enterprise = $this->route('enterprise');

        return $enterprise !== null && ($this->user()?->can('managePublicProfile', $enterprise) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'show_sector' => ['required', 'boolean'],
            'show_location' => ['required', 'boolean'],
            'show_registration' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'enabled.required' => 'حدّد إن كانت الصفحة العامة ظاهرة.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'enabled' => $this->boolean('enabled'),
            'show_sector' => $this->boolean('show_sector'),
            'show_location' => $this->boolean('show_location'),
            'show_registration' => $this->boolean('show_registration'),
        ]);
    }
}
