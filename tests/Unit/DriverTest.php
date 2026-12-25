<?php

declare(strict_types=1);

namespace Tests\Unit;

use Initearth\ThinkResponse\exception\Handle;
use Initearth\ThinkResponse\Response as ResponseService;
use Initearth\ThinkResponse\value\ResponseConfig;
use Initearth\ThinkUploader\Driver;
use Initearth\ThinkUploader\exception\UploadException;
use Initearth\ThinkUploader\facade\Uploader as UploaderFacade;
use League\Flysystem\Config;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnableToWriteFile;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;
use think\Container;
use think\File;
use think\Request;

final class DriverTest extends TestCase
{
    public function testRawFlysystemOperations(): void
    {
        $disk = UploaderFacade::disk('local');

        self::assertTrue($disk->put('raw/a.txt', 'hello'));
        self::assertTrue($disk->exists('raw/a.txt'));
        self::assertTrue($disk->fileExists('raw/a.txt'));
        self::assertFalse($disk->missing('raw/a.txt'));
        self::assertSame('hello', $disk->get('raw/a.txt'));
        self::assertSame(5, $disk->size('raw/a.txt'));
        self::assertSame('/uploads/raw/a.txt', $disk->url('raw/a.txt'));
        self::assertSame(['raw/a.txt'], $disk->files('raw'));
        self::assertSame(['raw/a.txt'], $disk->allFiles());

        self::assertTrue($disk->append('raw/a.txt', 'world', ' '));
        self::assertSame('hello world', $disk->get('raw/a.txt'));
        self::assertTrue($disk->prepend('raw/a.txt', 'say:', ' '));
        self::assertSame('say: hello world', $disk->get('raw/a.txt'));

        self::assertTrue($disk->copy('raw/a.txt', 'raw/b.txt'));
        self::assertTrue($disk->move('raw/b.txt', 'raw/c.txt'));
        self::assertTrue($disk->fileMissing('raw/b.txt'));
        self::assertTrue($disk->makeDirectory('nested/sub'));
        self::assertTrue($disk->directoryExists('nested/sub'));
        self::assertContains('nested', $disk->allDirectories());
        self::assertContains('nested/sub', $disk->allDirectories());
        self::assertTrue($disk->deleteDirectory('nested'));
        self::assertTrue($disk->delete('raw/a.txt', 'raw/c.txt'));
        self::assertTrue($disk->fileMissing('raw/a.txt'));
    }

    public function testPutFileAndDownloadResponse(): void
    {
        $source = $this->createTempFile('report.txt', 'report-body');
        $disk = UploaderFacade::disk('local');

        $path = $disk->putFile('docs', new File($source), 'sha256');
        self::assertIsString($path);
        self::assertStringStartsWith('docs/', $path);
        self::assertStringNotContainsString('\\', $path);
        self::assertSame('report-body', $disk->get($path));

        $download = $disk->download($path, 'report.txt');
        self::assertInstanceOf(StreamedResponse::class, $download);
        self::assertStringContainsString('attachment', (string) $download->headers->get('Content-Disposition'));

        ob_start();
        $download->sendContent();
        $body = ob_get_clean();
        self::assertSame('report-body', $body);
    }

    public function testResponseConfigOverridesAndCustomNameRule(): void
    {
        $this->setUploaderConfig([
            'response' => [
                'success_message' => '文件已保存',
                'include_url' => false,
                'include_meta' => false,
            ],
            'disks' => ['local' => [
                'root' => $this->tempDir,
                'response' => ['success_message' => '本地保存完成'],
            ]],
        ]);

        $source = $this->createTempFile('custom.bin', 'binary');
        $response = UploaderFacade::disk('local')->upload(new File($source), 'named', 'fixed.bin');
        $payload = $this->payload($response);

        self::assertSame('本地保存完成', $payload['message']);
        self::assertArrayNotHasKey('url', $payload['data']);
        self::assertArrayNotHasKey('size', $payload['data']);
        self::assertSame('named/fixed.bin', $payload['data']['path']);

        $closureResponse = UploaderFacade::disk('local')->upload(
            new File($source),
            'named',
            null,
            ['name_rule' => static fn (): string => 'generated']
        );
        self::assertSame('named/generated.bin', $this->payload($closureResponse)['data']['path']);
    }

    public function testThrowModeRethrowsWriteFailure(): void
    {
        $this->registerFailingDisk(true);
        $source = $this->createTempFile('fail.txt', 'body');

        $this->expectException(UnableToWriteFile::class);
        UploaderFacade::disk('failing')->upload(new File($source), 'sub', 'fail.txt');
    }

    public function testNonThrowModeReturnsUnifiedFailResponse(): void
    {
        $this->registerFailingDisk(false);
        $source = $this->createTempFile('fail.txt', 'body');

        $payload = $this->payload(UploaderFacade::disk('failing')->upload(new File($source), 'sub', 'fail.txt'));

        self::assertSame('fail', $payload['status']);
        self::assertSame(500, $payload['code']);
        self::assertSame('文件上传失败', $payload['message']);
    }

    public function testThinkResponseExceptionHandlerMapsUploadException(): void
    {
        $app = Container::getInstance();
        $response = $app->make(ResponseService::class);
        $handle = new Handle($app, ResponseConfig::fromArray([]), $response);
        $request = (new Request())->withHeader(['accept' => 'application/json']);

        $result = $handle->render($request, UploadException::diskNotFound('missing'));
        $payload = json_decode($result->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('error', $payload['status']);
        self::assertSame(400, $payload['code']);
        self::assertSame('Disk [missing] not found.', $payload['message']);
    }

    private function registerFailingDisk(bool $throw): void
    {
        $this->setUploaderConfig([
            'disks' => ['failing' => ['type' => 'failing', 'root' => $this->tempDir, 'throw' => $throw]],
        ]);

        UploaderFacade::extend('failing', static function ($app, array $config): Driver {
            return new class ($config) extends Driver {
                protected function createAdapter(): FilesystemAdapter
                {
                    return new class ($this->config['root']) extends LocalFilesystemAdapter {
                        #[\Override]
                        public function writeStream(string $path, $contents, Config $config): void
                        {
                            throw UnableToWriteFile::atLocation($path, 'simulated failure');
                        }
                    };
                }
            };
        });
    }
}
