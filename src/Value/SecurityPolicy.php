<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader\Value;

use Initearth\ThinkUploader\Validation\FileInspector;

/** 上传安全策略：默认白名单扩展名、禁止可执行后缀、按内容嗅探 MIME。 */
final readonly class SecurityPolicy
{
    /** @param list<string> $allowedExtensions */
    public function __construct(
        public array $allowedExtensions,
        public bool $forbidExecutable = true,
        public bool $sniffMagic = true,
    ) {
    }

    /** @param array<string, mixed> $config */
    public static function fromConfig(array $config): self
    {
        $security = is_array($config['security'] ?? null) ? $config['security'] : [];
        $allowed = $security['allowed_extensions'] ?? [];

        if (!is_array($allowed) || $allowed === []) {
            $allowed = FileInspector::defaultExtensions();
        }

        $extensions = [];
        foreach ($allowed as $extension) {
            if (is_string($extension)) {
                $extension = strtolower(ltrim(trim($extension), '.'));
                if ($extension !== '') {
                    $extensions[] = $extension;
                }
            }
        }

        return new self(
            allowedExtensions: array_values(array_unique($extensions)),
            forbidExecutable: ($security['forbid_executable'] ?? true) !== false,
            sniffMagic: ($security['sniff_magic'] ?? true) !== false,
        );
    }
}
