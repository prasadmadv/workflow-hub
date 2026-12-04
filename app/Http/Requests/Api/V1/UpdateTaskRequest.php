<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Project;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateTaskRequest extends FormRequest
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
        return [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'status' => [
                'sometimes',
                'required',
                Rule::in([
                    'todo', 'in_progress', 'in_review', 'done'
                ])
            ],
            'priority' => [
                'sometimes',
                'required',
                Rule::in([
                    'low', 'medium', 'high', 'critical'
                ])
            ],
            'estimated_hours' => [
                'nullable',
                'numeric',
                'gt:0'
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
            ],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator){
                if($validator->errors()->isNotEmpty()){
                    return;
                }

                $project = Project::where('organization_id', $this->route('organization'))
                    ->findOrFail($this->route('project'));
                $task = $project->tasks()
                    ->whereKey($this->route('task'))
                    ->firstOrFail();

                $startDate = $this->input('start_date', $task->start_date);
                $dueDate = $this->input('due_date', $task->due_date);

                if( $startDate !== null &&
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
