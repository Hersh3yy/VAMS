<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\DeleteApiMediaRequest;
use App\Http\Requests\StoreApiMediaRequest;
use App\Services\ImageService;
use App\Support\ErrorReference;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

final class MediaController extends BaseApiController
{
    public function __construct(
        private readonly ImageService $imageService,
    ) {}

    public function upload(StoreApiMediaRequest $request): JsonResponse
    {
        try {
            $file = $request->uploadedFile();
            $type = $request->mediaType();
            $folder = $type === 'video' ? 'videos' : 'images';

            $result = $this->imageService->storeImage(
                $file,
                "uploads/{$folder}/".$request->user()->id
            );

            return $this->success([
                'url' => $result['url'],
                'path' => $result['path'],
                'type' => $type,
                'size' => $file->getSize(),
                'original_name' => $file->getClientOriginalName(),
            ]);
        } catch (Exception $e) {
            return $this->error(ErrorReference::report($e, 'Upload failed on the server.'), 500);
        }
    }

    public function delete(DeleteApiMediaRequest $request): JsonResponse
    {
        try {
            $deleted = Storage::disk('spaces')->delete($request->storagePath());

            if (! $deleted) {
                return $this->notFound('File not found or could not be deleted');
            }

            return $this->success(message: 'File deleted successfully');
        } catch (Exception $e) {
            return $this->error(ErrorReference::report($e, 'Deletion failed on the server.'), 500);
        }
    }
}
