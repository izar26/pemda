<?php

declare(strict_types=1);

namespace App\Http\Requests\Audit;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class PurgeAuditLogArchiveRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        return $user->can('audit.purge')
            || $user->hasRole('Superadmin')
            || $user->roles()->where('is_system', true)->exists();
    }

    protected function failedAuthorization(): void
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Akses Ditolak. Hanya pengguna dengan izin audit.purge atau Superadmin yang berwenang melakukan pengarsipan dan pembersihan log.',
        ], 403));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ids' => ['nullable', 'array', 'max:5000'],
            'ids.*' => ['string', 'uuid'],
            'exclude_ids' => ['nullable', 'array', 'max:5000'],
            'exclude_ids.*' => ['string', 'uuid'],
            'filters' => ['nullable', 'array'],
            'filters.search' => ['nullable', 'string', 'max:255'],
            'filters.module' => ['nullable', 'string', 'max:50'],
            'filters.action' => ['nullable', 'string', 'max:50'],
            'filters.date_from' => ['nullable', 'date'],
            'filters.date_to' => ['nullable', 'date', 'after_or_equal:filters.date_from'],
            'filters.days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'cutoff_date' => ['nullable', 'date', 'before_or_equal:today'],
        ];
    }
}
