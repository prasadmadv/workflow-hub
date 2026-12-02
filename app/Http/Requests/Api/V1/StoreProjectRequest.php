<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProjectRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<mixed>|string>
     */
    public function rules(): array
    {
        $organization = $this->route('organization');

        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'type' => [
                'required',
                Rule::in([
                    'internal', 'client'
                ])
            ],
            'status' => [
                'sometimes',
                Rule::in([
                    'planning',
                    'active',
                    'on_hold',
                    'completed',
                    'cancelled'
                ])
            ],
            'client_id' => [
                Rule::requiredIf(fn () => $this->input('type') === 'client'),
                Rule::prohibitedIf(fn () => $this->input('type') === 'internal'),
                'nullable',
                'integer',
                Rule::exists('clients', 'id')
                    ->where('organization_id', $organization),
            ],

            'start_date' => ['nullable', 'date'],
            'due_date' => [
                'nullable',
                'date',
                'after_or_equal:start_date'
            ],
        ];
    }
}
