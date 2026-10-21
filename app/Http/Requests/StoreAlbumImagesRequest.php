<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasPlanUploadLimit;
use Illuminate\Foundation\Http\FormRequest;

final class StoreAlbumImagesRequest extends FormRequest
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
            'images' => ['required', 'array'],
            'images.*' => ['required', 'file', 'mimes:jpeg,png,jpg,gif,webp,heic,heif', "max:{$maxUploadKb}"],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $maxUploadKb = $this->planUploadLimitKb();

        return [
            'images.required' => 'Please select at least one image to upload.',
            'images.array' => 'Images must be provided as an array.',
            'images.*.required' => 'One or more image files are missing.',
            'images.*.file' => 'The uploaded file failed to upload. This may be due to file size limits, network issues, or unsupported file type.',
            'images.*.max' => 'Each image must be '.round($maxUploadKb / 1024).'MB or smaller on your current plan.',
            // PHP rejected the file before Laravel saw it (upload_max_filesize).
            'images.*.uploaded' => 'This image is larger than the server accepts ('.ini_get('upload_max_filesize').'B per file). Try a smaller export.',
            'images.*.mimes' => 'The file must be one of: jpeg, png, jpg, gif, webp, heic, heif. Detected type: :attribute',
            'images.*.image' => 'All files must be valid images (jpeg, png, jpg, gif, etc.).',
        ];
    }
}
