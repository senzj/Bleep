<?php

namespace App\Http\Requests\Chat;

use Illuminate\Foundation\Http\FormRequest;

class ForwardMessagesRequest extends FormRequest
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
            'source_conversation_id' => ['required', 'integer', 'exists:conversations,id'],
            'message_ids' => ['required', 'array', 'min:1', 'max:50'],
            'message_ids.*' => ['integer', 'distinct'],
            'conversation_ids' => ['required', 'array', 'min:1', 'max:23'],
            'conversation_ids.*' => ['integer', 'distinct', 'exists:conversations,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'message_ids.max' => 'You can forward at most 50 messages at a time.',
            'conversation_ids.max' => 'You can forward to at most 23 conversations at a time.',
        ];
    }
}
