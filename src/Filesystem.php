<?php

declare(strict_types=1);

namespace Initearth\ThinkUploader;

use think\helper\Str;

/**
 * 扩展官方 think\Filesystem：优先解析本包提供的远程存储驱动，
 * 未命中时回退到官方 think\filesystem\driver\*（如 local）。
 */
final class Filesystem extends \think\Filesystem
{
    protected $namespace = '\\Initearth\\ThinkUploader\\filesystem\\driver\\';

    #[\Override]
    protected function resolveClass(string $type): string
    {
        if (!str_contains($type, '\\')) {
            $class = $this->namespace . Str::studly($type);
            if (class_exists($class)) {
                return $class;
            }

            $official = '\\think\\filesystem\\driver\\' . Str::studly($type);
            if (class_exists($official)) {
                return $official;
            }
        }

        return parent::resolveClass($type);
    }
}
