<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasPlanUploadLimit;
use App\Models\Album;

class StoreAlbumRequest extends BaseEntityRequest
{
    use HasPlanUploadLimit;

    /**
     * Get the entity model class name
     */
    protected function getEntityModelClass(): string
    {
        return Album::class;
    }

    public function rules(): array
    {
        $rules = parent::rules();
        $rules['cover_image'][] = 'max:'.$this->planUploadLimitKb();

        return $rules;
    }
}
