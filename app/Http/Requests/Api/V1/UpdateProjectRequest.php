<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Carbon\Carbon;

class UpdateProjectRequest extends FormRequest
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
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'type' => [
                'sometimes',
                'required',
                Rule::in(['internal','client'])
            ],
            'status' => [
                'sometimes',
                'required',
                Rule::in([
                    'planning',
                    'active',
                    'on_hold',
                    'completed',
                    'cancelled'
                ])
            ],
            'client_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('clients', 'id')
                    ->where('organization_id', $organization)
            ],
            'start_date' => [
                'sometimes',
                'nullable',
                'date'
            ],
            'due_date' => [
                'sometimes',
                'nullable',
                'date',
            ]
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if($validator->errors()->isNotEmpty()) {
                    return;
                }

                $organization = $this->route('organization');
                $project = Project::where('organization_id', $organization)
                    ->findOrFail($this->route('project'));

                $type = $this->input('type', $project->type);
                $clientId = $this->input('client_id', $project->client_id);
                $startDate = $this->input('start_date', $project->start_date?->toDateString());
                $dueDate = $this->input('due_date', $project->due_date?->toDateString());

                if($type === 'internal' && $clientId !== null) {
                    $validator->errors()->add(
                        'client_id',
                        'Internal projects cannot have a client'
                    );
                }

                if($type === 'client' && $clientId === null) {
                    $validator->errors()->add(
                        'client_id',
                        'Client projects must have a client'
                    );
                }

                if (
                    $startDate !== null &&
                    $dueDate !== null &&
                    Carbon::parse($dueDate)->lt(Carbon::parse($startDate))
                ) {
                    $validator->errors()->add(
                        'due_date',
                        'The due date must be on or after the start date'
                    );
                }

            }
        ];
    }
}
