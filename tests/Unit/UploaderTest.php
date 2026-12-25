<?php

declare(strict_types=1);

namespace Tests\Unit;

use Initearth\ThinkResponse\contract\ResponsiveException;
use Initearth\ThinkResponse\http\JsonResponse;
use Initearth\ThinkUploader\Driver;
use Initearth\ThinkUploader\exception\UploadException;
use Initearth\ThinkUploader\facade\Uploader as UploaderFacade;
use Initearth\ThinkUploader\Uploader;
use Initearth\ThinkUploader\driver\Local;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Tests\TestCase;
use think\Container;
use think\File;
use UPLOAD_ERR_OK;

final class UploaderTest extends TestCase
{
    public function testServiceRegistersManagerAndDefaultDisk(): void
    {
        $manager = Container::getInstance()->make('uploader');
        self::assertInstanceOf(Uploader::class, $manager);
        self::assertSame('local', $manager->getDefaultDriver());
        self::assertInstanceOf(Local::class, $manager->disk());
        self::assertInstanceOf(Local::class, $manager->cloud('local'));
    }

    public function testUploadReturnsUnifiedSuccessResponseAndWritesFile(): void
    {
        $content = "\x89PNG\r\n\x1a\n" . 'png-bytes';
        $path = $this->createTempFile('avatar.png', $content);
        $response = UploaderFacade::disk('local')->upload(new File($path), 'images', 'avatar.png', [
            'validate' => ['size' => 1024, 'ext' => 'png'],
        ]);

        self::assertInstanceOf(JsonResponse::class, $response);
        $payload = $this->payload($response);

        self::assertSame('success', $payload['status']);
        self::assertSame(200, $payload['code']);
        self::assertSame('上传成功', $payload['message']);
        self::assertSame('images/avatar.png', $payload['data']['path']);
        self::assertSame('/uploads/images/avatar.png', $payload['data']['url']);
        self::assertSame('avatar.png', $payload['data']['name']);
        self::assertSame(strlen($content), $payload['data']['size']);
        self::assertSame('local', $payload['data']['disk']);
        self::assertFileExists($this->tempDir . '/images/avatar.png');
    }

    public function testUploadValidationFailureReturnsUnifiedErrorResponse(): void
    {
        $path = $this->createTempFile('virus.exe', 'binary');
        $response = UploaderFacade::disk('local')->upload(new File($path), '', null, [
            'validate' => ['ext' => 'png,jpg'],
        ]);

        $payload = $this->payload($response);
        self::assertSame('error', $payload['status']);
        self::assertSame(400, $payload['code']);
        self::assertSame('上传参数校验失败', $payload['message']);
        self::assertArrayHasKey('ext', $payload['error']);
    }

    public function testFacadeUploadReadsRequestFile(): void
    {
        $source = $this->createTempFile('request.png', 'file-from-request');
        $this->setRequestFiles([
            'image' => [
                'name' => 'request.png',
                'type' => 'image/png',
                'tmp_name' => $source,
                'error' => UPLOAD_ERR_OK,
            ],
        ]);

        $response = UploaderFacade::upload('image', 'local', ['ext' => 'png'], ['directory' => 'from-request']);
        $payload = $this->payload($response);

        self::assertSame('success', $payload['status']);
        self::assertStringStartsWith('from-request/', $payload['data']['path']);
        self::assertSame('request.png', $payload['data']['origin_name']);
    }

    public function testFacadeUploadMissingFieldReturnsErrorResponse(): void
    {
        $this->setRequestFiles([]);
        $payload = $this->payload(UploaderFacade::upload('missing'));

        self::assertSame('error', $payload['status']);
        self::assertSame(400, $payload['code']);
        self::assertArrayHasKey('missing', $payload['error']);
    }

    public function testDeleteResponseReturnsUnifiedResult(): void
    {
        $path = $this->createTempFile('remove.png', 'content');
        $response = UploaderFacade::disk('local')->upload(new File($path), '', 'remove.png');
        self::assertSame('success', $this->payload($response)['status']);

        $deleted = $this->payload(UploaderFacade::disk('local')->deleteResponse('remove.png'));
        self::assertSame('success', $deleted['status']);
        self::assertSame(['remove.png'], $deleted['data']['deleted']);

        $failed = $this->payload(UploaderFacade::disk('local')->deleteResponse('not-exists.png'));
        self::assertSame('error', $failed['status']);
        self::assertArrayHasKey('not-exists.png', $failed['error']['failed']);
    }

    public function testMissingDiskThrowsResponsiveException(): void
    {
        $manager = Container::getInstance()->make('uploader');

        try {
            $manager->disk('unknown');
            self::fail('Expected UploadException');
        } catch (UploadException $e) {
            self::assertInstanceOf(ResponsiveException::class, $e);
            self::assertSame(400, $e->responseCode());
            self::assertSame('Disk [unknown] not found.', $e->responseMessage());
        }
    }

    public function testMissingOptionalDriverPackageThrowsHelpfulException(): void
    {
        $this->setUploaderConfig([
            'disks' => ['aliyun' => ['type' => 'aliyun']],
        ]);

        $this->expectException(UploadException::class);
        $this->expectExceptionMessage('composer require yzh52521/flysystem-oss');

        Container::getInstance()->make('uploader')->disk('aliyun');
    }

    public function testExtendRegistersCustomDriver(): void
    {
        $this->setUploaderConfig([
            'disks' => ['custom' => ['type' => 'custom', 'root' => $this->tempDir]],
        ]);

        Container::getInstance()->make('uploader')->extend('custom', static function ($app, array $config): Driver {
            return new class ($config) extends Driver {
                protected function createAdapter(): FilesystemAdapter
                {
                    return new LocalFilesystemAdapter($this->config['root']);
                }
            };
        });

        self::assertInstanceOf(Driver::class, UploaderFacade::disk('custom'));
    }
}
