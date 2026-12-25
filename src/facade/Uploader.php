<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\facade;

use Initearth\ThinkResponse\http\JsonResponse;
use Initearth\ThinkUploader\Driver;
use Initearth\ThinkUploader\Uploader as UploaderManager;
use think\Facade;

/**
 * @method static Driver disk(?string $name = null)
 * @method static Driver cloud(?string $name = null)
 * @method static JsonResponse upload(string $field, ?string $disk = null, array $rules = [], array $options = [])
 * @method static JsonResponse deleteResponse(string|array $paths)
 * @method static string url(string $path)
 * @method static bool exists(string $path)
 * @method static bool delete(string|array $paths)
 *
 * @see UploaderManager
 */
final class Uploader extends Facade
{
    #[\Override]
    protected static function getFacadeClass(): string
    {
        return 'uploader';
    }
}
