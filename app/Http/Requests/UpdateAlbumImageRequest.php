<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasPlanUploadLimit;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateAlbumImageRequest extends FormRequest
{
    use HasPlanUploadLimit;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $maxUploadKb = $this->planUploadLimitKb();

        return [
            'title' => ['nullable', 'string', 'max:255'],
            'altText' => ['nullable', 'string', 'max:255'],
            'caption' => ['nullable', 'string'],
            'author' => ['nullable', 'string', 'max:255'],
            'dateCreated' => ['nullable', 'date'],
            'location' => ['nullable', 'string', 'max:255'],
            'tags' => ['nullable', 'string'],
            'image' => ['nullable', 'file', 'mimes:jpeg,png,jpg,gif,webp,heic,heif', "max:{$maxUploadKb}"],
            'published' => ['nullable', 'boolean'],
        ];
    }
}
