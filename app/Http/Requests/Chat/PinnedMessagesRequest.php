<?php

namespace App\Http\Requests\Chat;

use App\Services\Chat\MessageFilter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PinnedMessagesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:200'],
            'type' => ['nullable', Rule::in(MessageFilter::TYPES)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
