<?php

declare(strict_types=1);

namespace App\Http\Requests\Mobile;

use App\Models\Key;
use Illuminate\Foundation\Http\FormRequest;

class PassKeyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $key = $this->route('key');
        $user = $this->user();

        return $user !== null
            && $key instanceof Key
            && $user->can('pass', $key);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'holder_id' => ['required', 'string'],
            'confirmed' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * The chosen holder id, or null for the cupboard.
     */
    public function holderId(): ?string
    {
        $holderId = (string) $this->validated('holder_id');

        return $holderId === Key::CUPBOARD ? null : $holderId;
    }
}
