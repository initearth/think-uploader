<?php

declare(strict_types=1);

namespace Tests\Unit;

use AlibabaCloud\Oss\V2\Client;
use AlibabaCloud\Oss\V2\Config as SdkConfig;
use AlibabaCloud\Oss\V2\Credentials\StaticCredentialsProvider;
use DateTimeImmutable;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Initearth\ThinkResponse\contract\ResponsiveException;
use Initearth\ThinkResponse\exception\Handle;
use Initearth\ThinkResponse\http\JsonResponse;
use Initearth\ThinkResponse\Response as ResponseService;
use Initearth\ThinkResponse\value\ResponseConfig;
use Initearth\ThinkUploader\exception\UploadException;
use Initearth\ThinkUploader\facade\Uploader as UploaderFacade;
use Initearth\ThinkUploader\Storage\Cos\CosV5Adapter;
use Initearth\ThinkUploader\Storage\Oss\OssV2Adapter;
use Initearth\ThinkUploader\Storage\Qiniu\KodoAdapter;
use Initearth\ThinkUploader\Uploader;
use League\Flysystem\Config as FlysystemConfig;
use Psr\Http\Message\RequestInterface;
use Qcloud\Cos\Client as CosClient;
use Tests\Fixture\FlakyDisk;
use Tests\Fixture\MixedFilesRequest;
use Tests\Fixture\ThrowingDisk;
use Tests\TestCase;
use think\Container;
use think\Request;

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
        self::assertFileExists($this->tempDir.'/images/fixed.txt');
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
        self::assertSame('存储磁盘不存在', $payload['message']);
        self::assertStringNotContainsString('unknown', $payload['message']);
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
        $app = Container::getInstance()->make('app');
        $handle = new Handle($app, ResponseConfig::fromArray([]), Container::getInstance()->make(ResponseService::class));
        $request = (new Request())->withHeader(['accept' => 'application/json']);

        $exception = UploadException::diskNotFound('missing');
        self::assertInstanceOf(ResponsiveException::class, $exception);

        $result = $handle->render($request, $exception);
        $payload = json_decode($result->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('error', $payload['status']);
        self::assertSame(400, $payload['code']);
        self::assertSame('存储磁盘不存在', $payload['message']);
        self::assertStringContainsString('missing', $exception->getMessage());
    }

    public function testFilesystemManagerResolvesOfficialLocalDriver(): void
    {
        $manager = Container::getInstance()->make(\think\Filesystem::class);
        self::assertInstanceOf(\Initearth\ThinkUploader\Filesystem::class, $manager);
        self::assertInstanceOf(\think\filesystem\driver\Local::class, \think\facade\Filesystem::disk('local'));
    }

    public function testInitearthDiskResolvesAndGeneratesAbsoluteUrl(): void
    {
        $config = Container::getInstance()->make('config');
        $config->set(['filesystem' => [
            'default' => 'initearth',
            'disks' => [
                'initearth' => [
                    'type' => 'initearth',
                    'root' => $this->tempDir,
                    'url' => '/storage',
                    'domain' => 'https://cdn.example.com/',
                ],
            ],
        ]]);
        Container::getInstance()->delete(\think\Filesystem::class);

        $disk = \think\facade\Filesystem::disk('initearth');
        self::assertInstanceOf(\Initearth\ThinkUploader\Storage\Driver\Initearth::class, $disk);
        self::assertSame('https://cdn.example.com/storage/images/a.png', $disk->url('images/a.png'));

        $this->setRequestFiles([
            'file' => [
                'name' => 'ok.txt',
                'type' => 'text/plain',
                'tmp_name' => $this->createTempFile('ok.txt', 'text'),
                'error' => UPLOAD_ERR_OK,
            ],
        ]);

        $payload = $this->payload(UploaderFacade::upload('file', 'initearth', [], [
            'directory' => 'images',
            'name_rule' => static fn (): string => 'a',
        ]));

        self::assertSame('success', $payload['status']);
        self::assertSame('https://cdn.example.com/storage/images/a.txt', $payload['data']['url']);
        self::assertSame('initearth', $payload['data']['disk']);
        self::assertFileExists($this->tempDir.'/images/a.txt');
    }

    public function testInitearthDiskDefaultsToPublicStoragePathAndRelativeUrl(): void
    {
        $disk = Container::getInstance()->make(
            \Initearth\ThinkUploader\Storage\Driver\Initearth::class,
            ['config' => []]
        );

        self::assertStringEndsWith('/public/storage/a.png', str_replace('\\', '/', $disk->path('a.png')));
        self::assertSame('/storage/images/a.png', $disk->url('images/a.png'));
    }

    public function testAllRemoteDriversDeclarePackageAndExtendBaseDriver(): void
    {
        $drivers = [
            'aliyun' => 'alibabacloud/oss-v2',
            'qiniu' => 'initearth/qiniu-php-sdk',
            'qcloud' => 'qcloud/cos-sdk-v5',
            's3' => 'league/flysystem-aws-s3-v3',
            'google' => 'league/flysystem-google-cloud-storage',
            'ftp' => 'league/flysystem-ftp',
            'sftp' => 'league/flysystem-sftp-v3',
        ];

        foreach ($drivers as $type => $package) {
            $class = '\\Initearth\\ThinkUploader\\Storage\\Driver\\'.ucfirst($type);
            self::assertTrue(class_exists($class), $class.' should exist');
            self::assertSame($type, $class::DRIVER);
            self::assertSame($package, $class::PACKAGE);
        }
    }

    public function testBundledStorageAdaptersAreInstalled(): void
    {
        self::assertTrue(class_exists(\AlibabaCloud\Oss\V2\Client::class));
        self::assertTrue(class_exists(\Qcloud\Cos\Client::class));
        self::assertTrue(class_exists(\Qiniu\Auth::class));

        $qiniu = Container::getInstance()->make(
            \Initearth\ThinkUploader\Storage\Driver\Qiniu::class,
            ['config' => ['access_key' => 'ak', 'secret_key' => 'sk', 'bucket' => 'demo', 'domain' => 'https://cdn.example.com']]
        );
        self::assertSame('https://cdn.example.com/demo.txt', $qiniu->url('demo.txt'));

        $aliyun = Container::getInstance()->make(
            \Initearth\ThinkUploader\Storage\Driver\Aliyun::class,
            ['config' => [
                'access_key_id' => 'ak',
                'access_key_secret' => 'sk',
                'bucket' => 'demo',
                'region' => 'cn-hangzhou',
                'prefix' => 'uploads',
                'domain' => 'https://cdn.example.com',
            ]]
        );
        self::assertSame('https://cdn.example.com/uploads/images/a.png', $aliyun->url('images/a.png'));

        $qcloud = Container::getInstance()->make(
            \Initearth\ThinkUploader\Storage\Driver\Qcloud::class,
            ['config' => [
                'secret_id' => 'ak',
                'secret_key' => 'sk',
                'app_id' => '1250000000',
                'bucket' => 'demo',
                'region' => 'ap-guangzhou',
                'prefix' => 'uploads',
                'cdn' => 'https://cdn.example.com',
            ]]
        );
        self::assertSame('https://cdn.example.com/uploads/images/a.png', $qcloud->url('images/a.png'));
    }

    public function testOptionalRemoteDriversRequirePackage(): void
    {
        $drivers = [
            's3' => 'league/flysystem-aws-s3-v3',
            'google' => 'league/flysystem-google-cloud-storage',
            'ftp' => 'league/flysystem-ftp',
            'sftp' => 'league/flysystem-sftp-v3',
        ];

        foreach ($drivers as $type => $package) {
            $class = '\\Initearth\\ThinkUploader\\Storage\\Driver\\'.ucfirst($type);

            try {
                Container::getInstance()->make($class, [[]]);
                self::fail($class.' should require optional package '.$package);
            } catch (UploadException $e) {
                self::assertSame(500, $e->responseCode());
                self::assertSame('存储驱动未安装', $e->responseMessage());
                self::assertNull($e->errors());
                self::assertStringContainsString($package, $e->getMessage());
            }
        }
    }

    public function testMissingOptionalDriverPackageReturnsUnifiedFailResponse(): void
    {
        $config = Container::getInstance()->make('config');
        $config->set(['filesystem' => [
            'default' => 'local',
            'disks' => [
                'local' => ['type' => 'local', 'root' => $this->tempDir, 'url' => '/uploads'],
                's3' => ['type' => 's3', 'bucket' => 'demo'],
            ],
        ]]);
        Container::getInstance()->delete(\think\Filesystem::class);

        $this->setRequestFiles([
            'file' => [
                'name' => 'ok.txt',
                'type' => 'text/plain',
                'tmp_name' => $this->createTempFile('ok.txt', 'text'),
                'error' => UPLOAD_ERR_OK,
            ],
        ]);

        $payload = $this->payload(UploaderFacade::upload('file', 's3'));
        self::assertSame('fail', $payload['status']);
        self::assertSame(500, $payload['code']);
        self::assertSame('存储驱动未安装', $payload['message']);
        self::assertSame([], $payload['error']);
    }

    public function testUploaderDefaultDiskOverridesFilesystemDefault(): void
    {
        $this->setUploaderConfig(['default' => 'initearth']);
        $config = Container::getInstance()->make('config');
        $config->set(['filesystem' => [
            'default' => 'local',
            'disks' => [
                'local' => ['type' => 'local', 'root' => $this->tempDir, 'url' => '/uploads'],
                'initearth' => ['type' => 'initearth', 'root' => $this->tempDir, 'url' => '/storage'],
            ],
        ]]);
        Container::getInstance()->delete(\think\Filesystem::class);

        $this->setRequestFiles([
            'file' => [
                'name' => 'ok.txt',
                'type' => 'text/plain',
                'tmp_name' => $this->createTempFile('ok.txt', 'text'),
                'error' => UPLOAD_ERR_OK,
            ],
        ]);

        $payload = $this->payload(UploaderFacade::upload('file', null, [], [
            'name_rule' => static fn (): string => 'chosen',
        ]));
        self::assertSame('success', $payload['status']);
        self::assertSame('initearth', $payload['data']['disk']);
        self::assertSame('/storage/chosen.txt', $payload['data']['url']);
    }

    public function testUnknownUploadOptionReturnsErrorResponse(): void
    {
        $this->setRequestFiles([
            'file' => [
                'name' => 'ok.txt',
                'type' => 'text/plain',
                'tmp_name' => $this->createTempFile('ok.txt', 'text'),
                'error' => UPLOAD_ERR_OK,
            ],
        ]);

        $payload = $this->payload(UploaderFacade::upload('file', 'local', [], ['unknown' => 1]));
        self::assertSame('error', $payload['status']);
        self::assertSame(400, $payload['code']);
        self::assertArrayHasKey('options', $payload['error']);
    }

    public function testInvalidFileEntryInArrayReturnsErrorResponse(): void
    {
        Container::getInstance()->instance('request', new MixedFilesRequest([
            'images' => [
                'name' => 'ok.txt',
                'type' => 'text/plain',
                'tmp_name' => $this->createTempFile('ok.txt', 'text'),
                'error' => UPLOAD_ERR_OK,
            ],
        ]));

        $payload = $this->payload(UploaderFacade::upload('images', 'local'));
        self::assertSame('error', $payload['status']);
        self::assertSame(400, $payload['code']);
        self::assertArrayHasKey('images', $payload['error']);
    }

    public function testMultiFileUploadRollsBackOnFailure(): void
    {
        FlakyDisk::reset();
        $config = Container::getInstance()->make('config');
        $config->set(['filesystem' => [
            'default' => 'flaky',
            'disks' => [
                'flaky' => ['type' => FlakyDisk::class, 'root' => $this->tempDir, 'url' => '/uploads'],
            ],
        ]]);
        Container::getInstance()->delete(\think\Filesystem::class);

        $this->setRequestFiles([
            'images' => [
                'name' => ['a.txt', 'b.txt'],
                'type' => ['text/plain', 'text/plain'],
                'tmp_name' => [$this->createTempFile('a.txt', 'first'), $this->createTempFile('b.txt', 'second')],
                'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_OK],
            ],
        ]);

        $payload = $this->payload(UploaderFacade::upload('images', 'flaky', [], [
            'name_rule' => static fn (): string => 'fixed',
        ]));

        self::assertSame('fail', $payload['status']);
        self::assertSame(2, FlakyDisk::$putCalls);
        self::assertContains('fixed.txt', FlakyDisk::$deleted);
        self::assertFileDoesNotExist($this->tempDir.'/fixed.txt');
    }

    public function testUnexpectedExceptionIsLoggedAndMessageNotLeaked(): void
    {
        $config = Container::getInstance()->make('config');
        $config->set(['filesystem' => [
            'default' => 'throwing',
            'disks' => [
                'throwing' => ['type' => ThrowingDisk::class, 'root' => $this->tempDir],
            ],
        ]]);
        Container::getInstance()->delete(\think\Filesystem::class);

        $this->setRequestFiles([
            'file' => [
                'name' => 'ok.txt',
                'type' => 'text/plain',
                'tmp_name' => $this->createTempFile('ok.txt', 'text'),
                'error' => UPLOAD_ERR_OK,
            ],
        ]);

        $logger = $this->createMock(\Psr\Log\LoggerInterface::class);
        $logger->expects(self::once())->method('error');
        Container::getInstance()->instance(
            'uploader',
            new Uploader($config, Container::getInstance()->make('request'), $logger)
        );

        $payload = $this->payload(UploaderFacade::upload('file', 'throwing'));
        self::assertSame('fail', $payload['status']);
        self::assertSame(500, $payload['code']);
        self::assertStringNotContainsString('SECRET_SDK_CREDENTIAL', (string) json_encode($payload));
    }

    public function testMetadataCanVerifyRemoteStorage(): void
    {
        $this->setUploaderConfig(['verify_remote_meta' => true]);
        $this->setRequestFiles([
            'file' => [
                'name' => 'ok.txt',
                'type' => 'text/plain',
                'tmp_name' => $this->createTempFile('ok.txt', 'text'),
                'error' => UPLOAD_ERR_OK,
            ],
        ]);

        $payload = $this->payload(UploaderFacade::upload('file', 'local', [], [
            'name_rule' => static fn (): string => 'meta',
        ]));
        self::assertSame(4, $payload['data']['size']);
        self::assertSame('text/plain', $payload['data']['mime']);
    }

    public function testAdapterNormalizesUrlPathAndSupportsSignedUrls(): void
    {
        $cache = Container::getInstance()->make(\think\Cache::class);

        $qiniu = new \Initearth\ThinkUploader\Storage\Driver\Qiniu($cache, [
            'access_key' => 'ak',
            'secret_key' => 'sk',
            'bucket' => 'demo',
            'domain' => 'https://cdn.example.com',
        ]);
        self::assertSame('https://cdn.example.com/images/a.png', $qiniu->url('images//a.png'));

        $aliyun = new \Initearth\ThinkUploader\Storage\Driver\Aliyun($cache, [
            'access_key_id' => 'ak',
            'access_key_secret' => 'sk',
            'bucket' => 'demo',
            'region' => 'cn-hangzhou',
            'signed' => true,
            'expire' => 600,
        ]);
        self::assertStringContainsString('x-oss-signature=', $aliyun->url('images//a.png'));
    }

    public function testOssV2AdapterWritesAndDeletesThroughOfficialClient(): void
    {
        $history = [];
        $stack = HandlerStack::create(new MockHandler([
            new Response(200, ['ETag' => '"d41d8cd98f00b204e9800998ecf8427e"']),
            new Response(204),
        ]));
        $stack->push(Middleware::history($history));

        $client = new Client(new SdkConfig(
            region: 'cn-hangzhou',
            credentialsProvider: new StaticCredentialsProvider('ak', 'sk'),
        ), ['handler' => $stack]);

        $adapter = new OssV2Adapter([
            'access_key_id' => 'ak',
            'access_key_secret' => 'sk',
            'bucket' => 'demo',
            'region' => 'cn-hangzhou',
            'prefix' => 'uploads',
        ], $client);

        $adapter->write('images/a.png', 'hello', new FlysystemConfig());
        $adapter->delete('images/a.png');

        self::assertCount(2, (array) $history);
        self::assertSame('PUT', $history[0]['request']->getMethod());
        self::assertSame('demo.oss-cn-hangzhou.aliyuncs.com', $history[0]['request']->getUri()->getHost());
        self::assertSame('/uploads/images/a.png', $history[0]['request']->getUri()->getPath());
        self::assertSame('hello', (string) $history[0]['request']->getBody());
        self::assertSame('DELETE', $history[1]['request']->getMethod());
        self::assertSame('/uploads/images/a.png', $history[1]['request']->getUri()->getPath());
    }

    public function testCosV5AdapterWritesDeletesAndSignsThroughOfficialClient(): void
    {
        $client = new CosClient([
            'region' => 'ap-guangzhou',
            'scheme' => 'https',
            'credentials' => [
                'appId' => '1250000000',
                'secretId' => 'ak',
                'secretKey' => 'sk',
                'token' => null,
                'anonymous' => false,
            ],
        ]);

        $requests = [];
        $client->httpClient->getConfig('handler')->push(
            static function (callable $handler) use (&$requests): callable {
                return static function (RequestInterface $request, array $options) use (&$requests) {
                    $requests[] = $request;

                    return Create::promiseFor(new Response(200, ['ETag' => '"abc"']));
                };
            }
        );

        $adapter = new CosV5Adapter([
            'secret_id' => 'ak',
            'secret_key' => 'sk',
            'app_id' => '1250000000',
            'bucket' => 'demo',
            'region' => 'ap-guangzhou',
            'prefix' => 'uploads',
        ], $client);

        $adapter->write('images/a.png', 'hello', new FlysystemConfig());
        $adapter->delete('images/a.png');

        self::assertCount(2, $requests);
        /** @var list<RequestInterface> $requests */
        self::assertSame('PUT', $requests[0]->getMethod());
        self::assertSame('https', $requests[0]->getUri()->getScheme());
        self::assertSame('demo-1250000000.cos.ap-guangzhou.myqcloud.com', $requests[0]->getUri()->getHost());
        self::assertSame('/uploads/images/a.png', $requests[0]->getUri()->getPath());
        self::assertSame('hello', (string) $requests[0]->getBody());
        self::assertSame('DELETE', $requests[1]->getMethod());
        self::assertSame('/uploads/images/a.png', $requests[1]->getUri()->getPath());

        self::assertSame(
            'https://demo-1250000000.cos.ap-guangzhou.myqcloud.com/uploads/images/a.png',
            $adapter->getUrl('images/a.png')
        );
        self::assertStringContainsString('sign=', $adapter->getTemporaryUrl('images/a.png', time() + 600));
    }

    public function testKodoAdapterGeneratesPublicAndSignedUrls(): void
    {
        $adapter = new KodoAdapter([
            'access_key' => 'ak',
            'secret_key' => 'sk',
            'bucket' => 'demo',
            'domain' => 'https://cdn.example.com',
            'prefix' => 'uploads',
        ]);

        self::assertSame('https://cdn.example.com/uploads/images/a.png', $adapter->getUrl('images/a.png'));

        $signed = $adapter->getTemporaryUrl('images/a.png', time() + 600);
        self::assertStringStartsWith('https://cdn.example.com/uploads/images/a.png?e=', $signed);
        self::assertStringContainsString('&token=ak:', $signed);
    }

    public function testOssV2TemporaryUrlHonorsExpiration(): void
    {
        $adapter = new OssV2Adapter([
            'access_key_id' => 'ak',
            'access_key_secret' => 'sk',
            'bucket' => 'demo',
            'region' => 'cn-hangzhou',
        ]);

        $url = $adapter->temporaryUrl('images/a.png', new DateTimeImmutable('+600 seconds'), new FlysystemConfig());
        self::assertStringContainsString('x-oss-expires=600', $url);
    }

    public function testCosV5FileExistsReturnsFalseOnXmlNotFoundError(): void
    {
        $client = new CosClient([
            'region' => 'ap-guangzhou',
            'scheme' => 'https',
            'credentials' => [
                'appId' => '1250000000',
                'secretId' => 'ak',
                'secretKey' => 'sk',
                'token' => null,
                'anonymous' => false,
            ],
        ]);

        $client->httpClient->getConfig('handler')->push(
            static fn (callable $handler): callable => static fn (RequestInterface $request, array $options) => Create::promiseFor(
                new Response(404, [], '<Error><Code>NoSuchKey</Code><Message>The specified key does not exist.</Message></Error>')
            )
        );

        $adapter = new CosV5Adapter([
            'secret_id' => 'ak',
            'secret_key' => 'sk',
            'app_id' => '1250000000',
            'bucket' => 'demo',
            'region' => 'ap-guangzhou',
        ], $client);

        self::assertFalse($adapter->fileExists('missing.png'));
    }

    public function testMultiFileUploadDeduplicatesFixedNameRule(): void
    {
        $first = $this->createTempFile('a.txt', 'same');
        $second = $this->createTempFile('b.txt', 'same');

        $this->setRequestFiles([
            'images' => [
                'name' => ['a.txt', 'b.txt'],
                'type' => ['text/plain', 'text/plain'],
                'tmp_name' => [$first, $second],
                'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_OK],
            ],
        ]);

        $payload = $this->payload(UploaderFacade::uploadMany('images', 'local', [], [
            'directory' => 'batch',
            'name_rule' => static fn (): string => 'avatar',
        ]));

        self::assertSame('success', $payload['status']);
        self::assertSame(['batch/avatar.txt', 'batch/avatar-2.txt'], array_column($payload['data']['files'], 'path'));
    }

    public function testDefaultMessagesApplyWhenResponseConfigIsEmpty(): void
    {
        $this->setUploaderConfig(['response' => []]);
        $this->setRequestFiles([]);

        $payload = $this->payload(UploaderFacade::upload('file'));
        self::assertSame('error', $payload['status']);
        self::assertSame('上传参数校验失败', $payload['message']);
    }

    public function testRemoteDeleteNotFoundReturnsFileMissingError(): void
    {
        $config = Container::getInstance()->make('config');
        $filesystem = (array) $config->get('filesystem');
        $filesystem['disks']['notfound'] = ['type' => \Tests\Fixture\NotFoundRemoteDisk::class];
        $config->set(['filesystem' => $filesystem]);
        Container::getInstance()->delete(\think\Filesystem::class);

        $payload = $this->payload(UploaderFacade::delete('missing.png', 'notfound'));
        self::assertSame('error', $payload['status']);
        self::assertSame(['missing.png' => '文件不存在'], $payload['error']['failed']);
    }

    public function testForbiddenExecutableExtensionIsRejected(): void
    {
        $source = $this->createTempFile('shell.php', '<?php echo 1;');
        $this->setRequestFiles([
            'file' => [
                'name' => 'shell.php',
                'type' => 'application/octet-stream',
                'tmp_name' => $source,
                'error' => UPLOAD_ERR_OK,
            ],
        ]);

        $payload = $this->payload(UploaderFacade::upload('file', 'local', []));
        self::assertSame('error', $payload['status']);
        self::assertSame('禁止上传该类型文件', $payload['error']['file']);
        self::assertFileDoesNotExist($this->tempDir.'/shell.php');
    }

    public function testContentMismatchRejectsDisguisedImage(): void
    {
        $source = $this->createTempFile('fake.png', '<?php echo "pwned";');
        $this->setRequestFiles([
            'file' => [
                'name' => 'fake.png',
                'type' => 'image/png',
                'tmp_name' => $source,
                'error' => UPLOAD_ERR_OK,
            ],
        ]);

        $payload = $this->payload(UploaderFacade::upload('file', 'local', []));
        self::assertSame('error', $payload['status']);
        self::assertSame('文件内容类型不被允许', $payload['error']['file']);
    }

    public function testPathTraversalIsRejectedInDirectoryNameRuleAndDelete(): void
    {
        $source = $this->createTempFile('ok.txt', 'plain text');
        $this->setRequestFiles([
            'file' => [
                'name' => 'ok.txt',
                'type' => 'text/plain',
                'tmp_name' => $source,
                'error' => UPLOAD_ERR_OK,
            ],
        ]);

        $payload = $this->payload(UploaderFacade::upload('file', 'local', [], ['directory' => '../escape']));
        self::assertSame('error', $payload['status']);
        self::assertSame('存储路径不合法', $payload['message']);

        $payload = $this->payload(UploaderFacade::upload('file', 'local', [], [
            'name_rule' => static fn (): string => '../../evil',
        ]));
        self::assertSame('error', $payload['status']);
        self::assertSame('存储路径不合法', $payload['message']);

        $payload = $this->payload(UploaderFacade::delete('../secret.txt', 'local'));
        self::assertSame('error', $payload['status']);
        self::assertSame(['../secret.txt' => '存储路径不合法'], $payload['error']['failed']);
    }

    public function testCustomAllowedExtensionsOverrideDefault(): void
    {
        $this->setUploaderConfig(['security' => ['allowed_extensions' => ['bin']]]);
        $source = $this->createTempFile('data.bin', 'plain text');
        $this->setRequestFiles([
            'file' => [
                'name' => 'data.bin',
                'type' => 'application/octet-stream',
                'tmp_name' => $source,
                'error' => UPLOAD_ERR_OK,
            ],
        ]);

        $payload = $this->payload(UploaderFacade::upload('file', 'local', []));
        self::assertSame('success', $payload['status']);
    }

    public function testOverwriteFalseAvoidsReplacingExistingFile(): void
    {
        $source = $this->createTempFile('ok.txt', 'new content');
        $this->setRequestFiles([
            'file' => [
                'name' => 'ok.txt',
                'type' => 'text/plain',
                'tmp_name' => $source,
                'error' => UPLOAD_ERR_OK,
            ],
        ]);

        mkdir($this->tempDir.'/docs', 0777, true);
        file_put_contents($this->tempDir.'/docs/avatar.txt', 'old content');

        $payload = $this->payload(UploaderFacade::upload('file', 'local', [], [
            'directory' => 'docs',
            'name_rule' => static fn (): string => 'avatar',
        ]));
        self::assertSame('success', $payload['status']);
        self::assertSame('docs/avatar-2.txt', $payload['data']['path']);
        self::assertSame('old content', file_get_contents($this->tempDir.'/docs/avatar.txt'));

        $payload = $this->payload(UploaderFacade::upload('file', 'local', [], [
            'directory' => 'docs',
            'name_rule' => static fn (): string => 'avatar',
            'overwrite' => true,
        ]));
        self::assertSame('docs/avatar.txt', $payload['data']['path']);
        self::assertSame('new content', file_get_contents($this->tempDir.'/docs/avatar.txt'));
    }

    public function testUploadResultAndCustomResponseAdapter(): void
    {
        $adapter = new class implements \Initearth\ThinkUploader\Response\ResultAdapter {
            public function toResponse(\Initearth\ThinkUploader\Value\UploadResult $result): JsonResponse
            {
                return \Initearth\ThinkResponse\facade\Response::success(
                    ['custom' => true, 'path' => $result->data['path'] ?? null],
                    '自定义响应'
                );
            }
        };

        $source = $this->createTempFile('ok.txt', 'plain text');
        $this->setRequestFiles([
            'file' => [
                'name' => 'ok.txt',
                'type' => 'text/plain',
                'tmp_name' => $source,
                'error' => UPLOAD_ERR_OK,
            ],
        ]);

        $service = new \Initearth\ThinkUploader\Uploader(
            Container::getInstance()->make('config'),
            Container::getInstance()->make('request'),
            adapter: $adapter,
            filesystem: Container::getInstance()->make(\think\Filesystem::class),
        );

        $result = $service->uploadResult('file', 'local');
        self::assertTrue($result->success);
        self::assertSame(200, $result->code);
        self::assertNull($result->exception);

        $custom = $this->payload($service->upload('file', 'local'));
        self::assertSame('自定义响应', $custom['message']);
        self::assertTrue($custom['data']['custom']);
        self::assertStringEndsWith('.txt', $custom['data']['path']);
    }

    public function testUploaderDisksConfigMergesIntoFilesystem(): void
    {
        $config = Container::getInstance()->make('config');
        $config->set(['uploader' => [
            'disks' => [
                'custom' => ['type' => 'local', 'root' => $this->tempDir, 'url' => '/custom'],
            ],
        ]]);

        (new \Initearth\ThinkUploader\Service(Container::getInstance()->make('app')))->register();

        self::assertInstanceOf(\think\filesystem\driver\Local::class, \think\facade\Filesystem::disk('custom'));
    }

    public function testDefaultUploadsDiskIsAvailableAndHostConfigWins(): void
    {
        $config = Container::getInstance()->make('config');
        $config->set([
            'uploader' => require dirname(__DIR__, 2).'/src/config.php',
            'filesystem' => [
                'default' => 'local',
                'disks' => [
                    'local' => ['type' => 'local', 'root' => $this->tempDir, 'url' => '/uploads'],
                ],
            ],
        ]);

        (new \Initearth\ThinkUploader\Service(Container::getInstance()->make('app')))->register();

        self::assertSame('uploads', $config->get('uploader.default'));
        self::assertInstanceOf(
            \Initearth\ThinkUploader\Storage\Driver\Initearth::class,
            \think\facade\Filesystem::disk('uploads')
        );

        $config->set(['filesystem' => [
            'default' => 'local',
            'disks' => [
                'uploads' => ['type' => 'local', 'root' => $this->tempDir, 'url' => '/host-uploads'],
            ],
        ]]);
        Container::getInstance()->delete(\think\Filesystem::class);
        (new \Initearth\ThinkUploader\Service(Container::getInstance()->make('app')))->register();

        self::assertInstanceOf(\think\filesystem\driver\Local::class, \think\facade\Filesystem::disk('uploads'));
    }
}
