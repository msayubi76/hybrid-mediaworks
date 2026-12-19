<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateAllocationRunRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route already requires `can:admin`; checked again here as defence in depth.
        return $this->user()?->can('admin') ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            // Required by the service when the pool already has a run (correction).
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
