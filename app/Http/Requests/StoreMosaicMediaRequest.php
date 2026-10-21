<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesMosaicOwnership;
use App\Http\Requests\Concerns\HasPlanUploadLimit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

final class StoreMosaicMediaRequest extends FormRequest
{
    use AuthorizesMosaicOwnership;
    use HasPlanUploadLimit;

    /**
     * @return array<string, list<string>|string>
     */
    public function rules(): array
    {
        $maxUploadKb = $this->planUploadLimitKb();

        return [
            'media' => ['required', 'file', 'mimes:jpeg,png,jpg,gif,mp4,mov,avi,webp', "max:{$maxUploadKb}"],
        ];
    }

    public function uploadedFile(): UploadedFile
    {
        $file = $this->file('media');
        assert($file instanceof UploadedFile);

        return $file;
    }
}
