<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasPlanUploadLimit;
use App\Models\Album;

class UpdateAlbumRequest extends BaseEntityRequest
{
    use HasPlanUploadLimit;

    /**
     * Get the entity model class name
     */
    protected function getEntityModelClass(): string
    {
        return Album::class;
    }

    /**
     * Get the validation rules that apply to the request
     */
    public function rules(): array
    {
        $baseRules = parent::rules();

        // For updates, make title and description nullable
        // since user might only be updating cover image or published status
        $baseRules['title'] = ['nullable', 'string', 'max:255'];
        $baseRules['description'] = ['nullable', 'string'];

        // Add update-specific rules
        $baseRules['cover_image'][] = 'max:'.$this->planUploadLimitKb();
        $baseRules['selected_cover_image_id'] = ['nullable', 'exists:album_images,id'];
        $baseRules['published'] = ['nullable', 'boolean'];

        return $baseRules;
    }
}
