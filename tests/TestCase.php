<?php

declare(strict_types=1);

namespace Tests;

use Initearth\ThinkResponse\http\JsonResponse;
use PHPUnit\Framework\TestCase as BaseTestCase;
use think\Config;
use think\Container;
use think\Request;

abstract class TestCase extends BaseTestCase
{
    protected string $tempDir = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir() . '/think-uploader-test-' . bin2hex(random_bytes(6));
        mkdir($this->tempDir, 0777, true);

        $this->setUploaderConfig(['disks' => ['local' => ['root' => $this->tempDir]]]);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->tempDir);
        parent::tearDown();
    }

    /** @param array<string, mixed> $overrides */
    protected function setUploaderConfig(array $overrides = []): void
    {
        $defaults = require dirname(__DIR__) . '/src/config.php';
        $config = Container::getInstance()->make('config');
        if (!$config instanceof Config) {
            throw new \RuntimeException('Config service is not registered.');
        }

        $config->set(['uploader' => array_replace_recursive($defaults, $overrides)]);
        Container::getInstance()->delete('uploader');
    }

    /** @param array<string, mixed> $files */
    protected function setRequestFiles(array $files): void
    {
        $request = new Request();
        Container::getInstance()->instance('request', $request->withFiles($files));
    }

    /** @return array<string, mixed> */
    protected function payload(JsonResponse $response): array
    {
        return json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    protected function createTempFile(string $name = 'demo.png', string $content = "\x89PNG\r\n\x1a\n" . 'png-content'): string
    {
        $path = $this->tempDir . DIRECTORY_SEPARATOR . 'source-' . $name;
        file_put_contents($path, $content);

        return $path;
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir . DIRECTORY_SEPARATOR . $item;
            is_dir($path) ? $this->removeDir($path) : unlink($path);
        }

        rmdir($dir);
    }
}
