<?php

namespace App\Http\Requests\Assessment;

use Illuminate\Foundation\Http\FormRequest;

/** Draft of one person-period (see AssessmentDrafts). Field text is kept as typed, so values are strings. */
class AssessmentDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $rules = [
            'cycle_id' => ['required', 'integer', 'min:1'],
            'kind' => ['required', 'in:score,review'],
            'subject_id' => ['required', 'integer', 'min:1'],
        ];
        if ($this->isMethod('DELETE')) {
            return $rules;
        }

        return $rules + [
            'payload' => ['required', 'array:items,positive,negative,reason,mode,scope'],
            'payload.items' => ['present', 'array', 'max:200'],
            'payload.items.*' => ['array:score,inputs,note,flag'],
            'payload.items.*.score' => ['nullable', 'string', 'max:16'],
            'payload.items.*.inputs' => ['sometimes', 'array', 'max:26'],
            'payload.items.*.inputs.*' => ['nullable', 'string', 'max:32'],
            'payload.items.*.note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'payload.items.*.flag' => ['sometimes', 'boolean'],
            'payload.positive' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'payload.negative' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'payload.reason' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'payload.mode' => ['sometimes', 'in:approve,correct,return'],
            'payload.scope' => ['sometimes', 'in:items,all'],
        ];
    }
}
