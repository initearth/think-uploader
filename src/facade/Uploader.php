<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\facade;

use Initearth\ThinkResponse\http\JsonResponse;
use Initearth\ThinkUploader\Uploader as UploaderService;
use Initearth\ThinkUploader\Value\UploadResult;
use think\Facade;

/**
 * @method static JsonResponse upload(string $field = 'file', ?string $disk = null, array<string, mixed>|string $rules = [], array<string, mixed> $options = [])
 * @method static JsonResponse uploadMany(string $field = 'file', ?string $disk = null, array<string, mixed>|string $rules = [], array<string, mixed> $options = [])
 * @method static JsonResponse delete(string|array<int, string> $paths, ?string $disk = null)
 * @method static UploadResult uploadResult(string $field = 'file', ?string $disk = null, array<string, mixed>|string $rules = [], array<string, mixed> $options = [])
 * @method static UploadResult uploadManyResult(string $field = 'file', ?string $disk = null, array<string, mixed>|string $rules = [], array<string, mixed> $options = [])
 * @method static UploadResult deleteResult(string|array<int, string> $paths, ?string $disk = null)
 *
 * @see UploaderService
 */
final class Uploader extends Facade
{
    #[\Override]
    protected static function getFacadeClass(): string
    {
        return 'uploader';
    }
}
