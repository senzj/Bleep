<?php

namespace App\Http\Requests\Chat;

use App\Services\Chat\ChatThemeService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePersonalThemeRequest extends FormRequest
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
            'theme' => ['required', 'array'],
            'theme.background' => ['required', 'array'],
            'theme.background.type' => ['required', Rule::in(ChatThemeService::BACKGROUND_TYPES)],
            'theme.background.color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'theme.background.gradient' => ['nullable', 'array'],
            'theme.background.gradient.angle' => ['nullable', 'integer', 'between:0,360'],
            'theme.background.gradient.from' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'theme.background.gradient.to' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'theme.background.image_path' => ['nullable', 'string', 'max:2048'],
            'theme.bubbleStyle' => ['required', Rule::in(ChatThemeService::BUBBLE_STYLES)],
            'conversation_id' => ['nullable', 'integer', 'exists:conversations,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'theme.background.type.in' => 'Choose a valid chat background.',
            'theme.bubbleStyle.in' => 'Choose a valid bubble colour.',
        ];
    }
}
