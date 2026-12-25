<?php

declare(strict_types=1);

namespace Tests\Contract;

use AlibabaCloud\Oss\V2\Client;
use AlibabaCloud\Oss\V2\Config as SdkConfig;
use AlibabaCloud\Oss\V2\Credentials\StaticCredentialsProvider;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Initearth\ThinkUploader\Storage\Cos\CosV5Adapter;
use Initearth\ThinkUploader\Storage\MetadataProvider;
use Initearth\ThinkUploader\Storage\Oss\OssV2Adapter;
use Initearth\ThinkUploader\Storage\Qiniu\KodoAdapter;
use League\Flysystem\UnableToDeleteDirectory;
use Qcloud\Cos\Client as CosClient;
use Tests\TestCase;

/** 三个对象存储适配器共享的行为契约。 */
final class ObjectStorageAdapterTest extends TestCase
{
    public function testMetadataSingleHeadReturnsSizeAndMime(): void
    {
        $history = [];
        $stack = HandlerStack::create(new MockHandler([
            new Response(200, ['Content-Length' => '12', 'Content-Type' => 'image/png']),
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
        ], $client);

        self::assertInstanceOf(MetadataProvider::class, $adapter);
        $attributes = $adapter->metadata('images/a.png');

        self::assertCount(1, (array) $history);
        self::assertSame('HEAD', $history[0]['request']->getMethod());
        self::assertSame(12, $attributes->fileSize());
        self::assertSame('image/png', $attributes->mimeType());
    }

    public function testOssDeleteDirectoryUsesBatchRequest(): void
    {
        $history = [];
        $stack = HandlerStack::create(new MockHandler([
            new Response(200, [], '<?xml version="1.0" encoding="UTF-8"?>'
                .'<ListBucketResult><Name>demo</Name><Prefix>uploads/docs/</Prefix><IsTruncated>false</IsTruncated>'
                .'<Contents><Key>uploads/docs/a.txt</Key></Contents>'
                .'<Contents><Key>uploads/docs/b.txt</Key></Contents></ListBucketResult>'),
            new Response(200, [], '<?xml version="1.0" encoding="UTF-8"?>'
                .'<DeleteResult><Deleted><Key>uploads/docs/a.txt</Key></Deleted></DeleteResult>'),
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

        $adapter->deleteDirectory('docs');

        self::assertCount(2, (array) $history);
        self::assertSame('GET', $history[0]['request']->getMethod());
        self::assertSame('POST', $history[1]['request']->getMethod());
        self::assertStringContainsString('<Quiet>false</Quiet>', (string) $history[1]['request']->getBody());
        self::assertSame(2, substr_count((string) $history[1]['request']->getBody(), '<Object>'));
    }

    public function testCosDeleteDirectoryDetectsPerObjectErrors(): void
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

        $client->httpClient->getConfig('handler')->push(new MockHandler([
            new Response(200, [], '<?xml version="1.0" encoding="UTF-8"?>'
                .'<ListBucketResult><Name>demo</Name><Prefix>uploads/docs/</Prefix><IsTruncated>false</IsTruncated>'
                .'<Contents><Key>uploads/docs/a.txt</Key></Contents></ListBucketResult>'),
            new Response(200, [], '<?xml version="1.0" encoding="UTF-8"?>'
                .'<DeleteResult><Error><Key>uploads/docs/a.txt</Key><Code>AccessDenied</Code>'
                .'<Message>Denied</Message></Error></DeleteResult>'),
        ]));

        $adapter = new CosV5Adapter([
            'secret_id' => 'ak',
            'secret_key' => 'sk',
            'app_id' => '1250000000',
            'bucket' => 'demo',
            'region' => 'ap-guangzhou',
            'prefix' => 'uploads',
        ], $client);

        $this->expectException(UnableToDeleteDirectory::class);
        $adapter->deleteDirectory('docs');
    }

    public function testAllAdaptersEncodeKeySegmentsConsistently(): void
    {
        $oss = new OssV2Adapter([
            'access_key_id' => 'ak',
            'access_key_secret' => 'sk',
            'bucket' => 'demo',
            'region' => 'cn-hangzhou',
            'domain' => 'cdn.example.com',
            'prefix' => 'uploads',
        ]);
        $cos = new CosV5Adapter([
            'secret_id' => 'ak',
            'secret_key' => 'sk',
            'app_id' => '1250000000',
            'bucket' => 'demo',
            'region' => 'ap-guangzhou',
            'cdn' => 'cdn.example.com',
            'prefix' => 'uploads',
        ]);
        $qiniu = new KodoAdapter([
            'access_key' => 'ak',
            'secret_key' => 'sk',
            'bucket' => 'demo',
            'domain' => 'https://cdn.example.com',
            'prefix' => 'uploads',
        ]);

        foreach ([$oss, $cos, $qiniu] as $adapter) {
            self::assertSame(
                'https://cdn.example.com/uploads/images/a%20b.png',
                $adapter->getUrl('images/a b.png')
            );
        }
    }
}
