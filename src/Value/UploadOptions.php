<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\Value;

use Closure;
use Initearth\ThinkUploader\exception\UploadException;
use think\File;

/** 上传选项值对象，集中校验并消除松散数组带来的隐式契约。 */
final readonly class UploadOptions
{
    /**
     * @param array<string, mixed>        $write
     * @param array<string, mixed>|string|null $validate
     */
    public function __construct(
        public string $directory = '',
        public string|Closure|null $nameRule = null,
        public array $write = [],
        public array|string|null $validate = null,
        public bool $overwrite = false,
    ) {
    }

    /** @param array<string, mixed> $options */
    public static function fromArray(array $options): self
    {
        $known = ['directory', 'name_rule', 'write', 'validate', 'overwrite'];
        $unknown = array_diff(array_keys($options), $known);
        if ($unknown !== []) {
            throw UploadException::invalidOptions(array_values($unknown));
        }

        $nameRule = $options['name_rule'] ?? null;
        if ($nameRule !== null && !is_string($nameRule) && !$nameRule instanceof Closure) {
            throw UploadException::invalidOptions(['name_rule']);
        }

        if (is_string($nameRule)
            && !in_array($nameRule, hash_algos(), true)
            && !is_callable($nameRule)
        ) {
            throw UploadException::invalidOptions(['name_rule']);
        }

        if ($nameRule instanceof Closure || (is_string($nameRule) && is_callable($nameRule))) {
            $rule = $nameRule;
            $nameRule = static function (File $file) use ($rule): string {
                return StoragePath::normalizeName((string) $rule($file));
            };
        }

        $directory = (string) ($options['directory'] ?? '');

        return new self(
            directory: $directory === '' ? '' : StoragePath::normalize($directory, 'directory'),
            nameRule: $nameRule,
            write: (array) ($options['write'] ?? []),
            validate: $options['validate'] ?? null,
            overwrite: ($options['overwrite'] ?? false) !== false,
        );
    }
}
