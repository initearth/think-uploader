<?php

declare(strict_types=1);

namespace Tests\Unit;

use Initearth\ThinkResponse\contract\ResponsiveException;
use Initearth\ThinkResponse\exception\Handle;
use Initearth\ThinkResponse\http\JsonResponse;
use Initearth\ThinkResponse\Response as ResponseService;
use Initearth\ThinkResponse\value\ResponseConfig;
use Initearth\ThinkUploader\exception\UploadException;
use Initearth\ThinkUploader\facade\Uploader as UploaderFacade;
use Initearth\ThinkUploader\Uploader;
use Tests\TestCase;
use think\Container;
use think\Request;
use UPLOAD_ERR_OK;

final class UploaderTest extends TestCase
{
    public function testServiceRegistersUploader(): void
    {
        self::assertInstanceOf(Uploader::class, Container::getInstance()->make('uploader'));
    }

    public function testSingleUploadReturnsUnifiedSuccessResponse(): void
    {
        $source = $this->createTempFile('avatar.txt', 'plain text');
        $this->setRequestFiles([
            'image' => [
                'name' => 'avatar.txt',
                'type' => 'text/plain',
                'tmp_name' => $source,
                'error' => UPLOAD_ERR_OK,
            ],
        ]);

        $response = UploaderFacade::upload('image', null, [
            'fileSize' => 1024,
            'fileExt' => 'txt',
            'fileMime' => 'text/plain',
        ], ['directory' => 'images', 'name_rule' => static fn (): string => 'fixed']);

        self::assertInstanceOf(JsonResponse::class, $response);
        $payload = $this->payload($response);

        self::assertSame('success', $payload['status']);
        self::assertSame(200, $payload['code']);
        self::assertSame('上传成功', $payload['message']);
        self::assertSame('images/fixed.txt', $payload['data']['path']);
        self::assertSame('/uploads/images/fixed.txt', $payload['data']['url']);
        self::assertSame('fixed.txt', $payload['data']['name']);
        self::assertSame('avatar.txt', $payload['data']['origin_name']);
        self::assertSame(10, $payload['data']['size']);
        self::assertSame('text/plain', $payload['data']['mime']);
        self::assertSame('local', $payload['data']['disk']);
        self::assertFileExists($this->tempDir . '/images/fixed.txt');
    }

    public function testNativeValidationFailureReturnsUnifiedErrorResponse(): void
    {
        $source = $this->createTempFile('virus.exe', 'binary');
        $this->setRequestFiles([
            'image' => [
                'name' => 'virus.exe',
                'type' => 'application/octet-stream',
                'tmp_name' => $source,
                'error' => UPLOAD_ERR_OK,
            ],
        ]);

        $payload = $this->payload(UploaderFacade::upload('image', 'local', ['fileExt' => 'jpg,png']));

        self::assertSame('error', $payload['status']);
        self::assertSame(400, $payload['code']);
        self::assertSame('上传参数校验失败', $payload['message']);
        self::assertArrayHasKey('image', $payload['error']);
    }

    public function testConfiguredDefaultRulesApply(): void
    {
        $this->setUploaderConfig(['rules' => ['fileSize' => 4]]);
        $source = $this->createTempFile('big.txt', 'plain text');
        $this->setRequestFiles([
            'file' => [
                'name' => 'big.txt',
                'type' => 'text/plain',
                'tmp_name' => $source,
                'error' => UPLOAD_ERR_OK,
            ],
        ]);

        $payload = $this->payload(UploaderFacade::upload());
        self::assertSame('error', $payload['status']);
        self::assertArrayHasKey('file', $payload['error']);
    }

    public function testMultiFileUpload(): void
    {
        $first = $this->createTempFile('a.txt', 'first');
        $second = $this->createTempFile('b.txt', 'second');

        $this->setRequestFiles([
            'images' => [
                'name' => ['a.txt', 'b.txt'],
                'type' => ['text/plain', 'text/plain'],
                'tmp_name' => [$first, $second],
                'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_OK],
            ],
        ]);

        $payload = $this->payload(UploaderFacade::uploadMany('images', 'local', ['fileExt' => 'txt'], [
            'directory' => 'batch',
        ]));

        self::assertSame('success', $payload['status']);
        self::assertSame(2, $payload['data']['count']);
        self::assertCount(2, $payload['data']['files']);
        self::assertStringStartsWith('batch/', $payload['data']['files'][0]['path']);
        self::assertSame(['a.txt', 'b.txt'], array_column($payload['data']['files'], 'origin_name'));
    }

    public function testUploadManyRejectsSingleFile(): void
    {
        $source = $this->createTempFile('one.txt', 'single');
        $this->setRequestFiles([
            'image' => [
                'name' => 'one.txt',
                'type' => 'text/plain',
                'tmp_name' => $source,
                'error' => UPLOAD_ERR_OK,
            ],
        ]);

        $payload = $this->payload(UploaderFacade::uploadMany('image'));
        self::assertSame('error', $payload['status']);
        self::assertArrayHasKey('image', $payload['error']);
    }

    public function testMissingFieldReturnsErrorResponse(): void
    {
        $this->setRequestFiles([]);
        $payload = $this->payload(UploaderFacade::upload('missing'));

        self::assertSame('error', $payload['status']);
        self::assertSame(400, $payload['code']);
        self::assertArrayHasKey('missing', $payload['error']);
    }

    public function testInvalidDiskReturnsErrorResponse(): void
    {
        $source = $this->createTempFile('ok.txt', 'text');
        $this->setRequestFiles([
            'file' => [
                'name' => 'ok.txt',
                'type' => 'text/plain',
                'tmp_name' => $source,
                'error' => UPLOAD_ERR_OK,
            ],
        ]);

        $payload = $this->payload(UploaderFacade::upload('file', 'unknown'));
        self::assertSame('error', $payload['status']);
        self::assertArrayHasKey('disk', $payload['error']);
    }

    public function testDeleteReturnsUnifiedResult(): void
    {
        $source = $this->createTempFile('remove.txt', 'content');
        $this->setRequestFiles([
            'file' => [
                'name' => 'remove.txt',
                'type' => 'text/plain',
                'tmp_name' => $source,
                'error' => UPLOAD_ERR_OK,
            ],
        ]);

        $uploaded = $this->payload(UploaderFacade::upload('file', 'local', [], [
            'name_rule' => static fn (): string => 'remove',
        ]));
        $path = $uploaded['data']['path'];

        $deleted = $this->payload(UploaderFacade::delete($path));
        self::assertSame('success', $deleted['status']);
        self::assertSame([$path], $deleted['data']['deleted']);

        $failed = $this->payload(UploaderFacade::delete('not-exists.txt'));
        self::assertSame('error', $failed['status']);
        self::assertArrayHasKey('not-exists.txt', $failed['error']['failed']);
    }

    public function testResponseConfigOverrides(): void
    {
        $this->setUploaderConfig([
            'response' => [
                'success_message' => '文件已保存',
                'include_url' => false,
                'include_meta' => false,
            ],
        ]);

        $source = $this->createTempFile('ok.txt', 'text');
        $this->setRequestFiles([
            'file' => [
                'name' => 'ok.txt',
                'type' => 'text/plain',
                'tmp_name' => $source,
                'error' => UPLOAD_ERR_OK,
            ],
        ]);

        $payload = $this->payload(UploaderFacade::upload('file'));
        self::assertSame('文件已保存', $payload['message']);
        self::assertArrayNotHasKey('url', $payload['data']);
        self::assertArrayNotHasKey('size', $payload['data']);
    }

    public function testThinkResponseExceptionHandlerMapsUploadException(): void
    {
        $app = Container::getInstance();
        $handle = new Handle($app, ResponseConfig::fromArray([]), $app->make(ResponseService::class));
        $request = (new Request())->withHeader(['accept' => 'application/json']);

        $exception = UploadException::diskNotFound('missing');
        self::assertInstanceOf(ResponsiveException::class, $exception);

        $result = $handle->render($request, $exception);
        $payload = json_decode($result->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('error', $payload['status']);
        self::assertSame(400, $payload['code']);
        self::assertSame('Disk [missing] not found.', $payload['message']);
    }
}
