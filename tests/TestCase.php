<?php

declare(strict_types=1);

namespace Tests;

use Initearth\ThinkResponse\http\JsonResponse;
use PHPUnit\Framework\TestCase as BaseTestCase;
use think\Config;
use think\Container;
use think\Filesystem;
use think\Request;

abstract class TestCase extends BaseTestCase
{
    protected string $tempDir = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir().'/think-uploader-test-'.bin2hex(random_bytes(6));
        mkdir($this->tempDir, 0777, true);

        $this->setUploaderConfig();
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->tempDir);
        parent::tearDown();
    }

    /** @param array<string, mixed> $overrides */
    protected function setUploaderConfig(array $overrides = []): void
    {
        $config = Container::getInstance()->make('config');
        if (!$config instanceof Config) {
            throw new \RuntimeException('Config service is not registered.');
        }

        $config->set([
            'uploader' => array_replace_recursive(
                require dirname(__DIR__).'/src/config.php',
                ['default' => 'local'],
                $overrides
            ),
            'filesystem' => [
                'default' => 'local',
                'disks' => [
                    'local' => [
                        'type' => 'local',
                        'root' => $this->tempDir,
                        'url' => '/uploads',
                        'visibility' => 'public',
                    ],
                ],
            ],
        ]);

        Container::getInstance()->delete('uploader');
        Container::getInstance()->delete(Filesystem::class);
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

    protected function createTempFile(string $name = 'demo.txt', string $content = 'plain text'): string
    {
        $path = $this->tempDir.DIRECTORY_SEPARATOR.'source-'.$name;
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

            $path = $dir.DIRECTORY_SEPARATOR.$item;
            is_dir($path) ? $this->removeDir($path) : unlink($path);
        }

        rmdir($dir);
    }
}
