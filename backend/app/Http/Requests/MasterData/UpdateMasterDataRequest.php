<?php

declare(strict_types=1);

namespace App\Http\Requests\MasterData;

use App\Services\Master\MasterDataService;
use App\Services\Master\MasterEntityRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class UpdateMasterDataRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('master.edit');
    }

    protected function failedAuthorization(): void
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Anda tidak memiliki hak akses untuk mengubah master data.',
        ], 403));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $entity = (string) $this->route('entity');
        $id = (string) $this->route('id');
        $registry = app(MasterEntityRegistry::class);
        $config = $registry->getConfig($entity);
        $registry->assertValidUuid($config, $id);

        return app(MasterDataService::class)->buildValidationRules($config, $entity, $id);
    }
}
