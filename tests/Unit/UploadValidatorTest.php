<?php

declare(strict_types=1);

namespace Tests\Unit;

use Initearth\ThinkUploader\UploadValidator;
use Tests\TestCase;
use think\File;

final class UploadValidatorTest extends TestCase
{
    public function testValidFilePasses(): void
    {
        $path = $this->createTempFile('ok.txt', 'plain text');
        $errors = (new UploadValidator())->validate(new File($path), [
            'size' => 1024,
            'ext' => 'txt,jpg',
            'mime' => 'text/plain',
        ]);

        self::assertSame([], $errors);
    }

    public function testSizeLimitReturnsError(): void
    {
        $path = $this->createTempFile('big.png', str_repeat('a', 2048));
        $errors = (new UploadValidator())->validate(new File($path), ['size' => 1024]);

        self::assertArrayHasKey('size', $errors);
        self::assertStringContainsString('1KB', $errors['size']);
    }

    public function testExtensionWhitelistReturnsError(): void
    {
        $path = $this->createTempFile('bad.exe', 'binary');
        $errors = (new UploadValidator())->validate(new File($path), ['ext' => 'png,jpg']);

        self::assertArrayHasKey('ext', $errors);
        self::assertStringContainsString('png, jpg', $errors['ext']);
    }

    public function testMimeWhitelistReturnsError(): void
    {
        $path = $this->createTempFile('doc.txt', 'plain text');
        $errors = (new UploadValidator())->validate(new File($path), ['mime' => ['application/x-unknown']]);

        self::assertArrayHasKey('mime', $errors);
    }

    public function testEmptyRulesAllowAnyFile(): void
    {
        $path = $this->createTempFile('any.bin', str_repeat('b', 100));
        self::assertSame([], (new UploadValidator())->validate(new File($path), []));
    }
}
