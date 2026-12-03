<?php

declare(strict_types=1);

namespace App\Http\Requests\Risiko;

use Illuminate\Foundation\Http\FormRequest;

class DestroyKejadianRisikoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('kejadian_risiko.delete');
    }

    public function rules(): array
    {
        return [];
    }
}
