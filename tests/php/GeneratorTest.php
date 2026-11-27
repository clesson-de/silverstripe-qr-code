<?php

declare(strict_types=1);

namespace Clesson\QrCode\Tests;

use Clesson\QrCode\Constant\QrFields;
use Clesson\QrCode\Exception\QrInputException;
use Clesson\QrCode\Service\QrGenerator;
use Clesson\QrCode\Service\QrLogo;
use Clesson\QrCode\Service\QrRequest;
use Clesson\QrCode\Service\QrValidator;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\Result\ResultInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use SilverStripe\Dev\SapphireTest;
use RuntimeException;
use Zxing\QrReader;

/**
 * Verify actual pixels, encoded data, upload bounds and request-owned cleanup.
 *
 * @package Clesson\QrCode
 * @subpackage Tests
 */
class GeneratorTest extends SapphireTest
{
    /** Image generation tests do not persist any ORM records. */
    protected $usesDatabase = false;

    /** Returns multipart-style settings with string-valued fields. */
    private function input(array $changes = []): array
    {
        $defaults = QrFields::defaults();
        $defaults['url'] = 'https://example.org/path?test=1&other=2';
        $defaults['size'] = (string) $defaults['size'];
        return array_replace($defaults, $changes);
    }

    /** Reject untrusted identifiers, schemes, types and byte-length violations. */
    #[DataProvider('invalidInputs')]
    public function testInvalidSettings(array $changes, string $key): void
    {
        try {
            (new QrValidator())->validate($this->input($changes));
            self::fail('Invalid settings accepted.');
        } catch (QrInputException $exception) {
            self::assertSame($key, $exception->translationKey);
        }
    }

    /** Provides invalid values without requiring filesystem or ORM state. */
    public static function invalidInputs(): array
    {
        return [
            [['url' => '/relative'], 'URL'],
            [['url' => 'javascript:alert(1)'], 'URL'],
            [['url' => 'ftp://example.org'], 'URL'],
            [['url' => 'https://user:secret@example.org'], 'URL'],
            [['url' => "https://example.org/a\nb"], 'URL'],
            [['url' => 'https://example.org/a b'], 'URL'],
            [['url' => 'https://example.org/' . str_repeat('a', 2048)], 'URL'],
            [['url' => ['https://example.org']], 'INPUT'],
            [['format' => 'pdf'], 'INPUT'],
            [['level' => 'X'], 'INPUT'],
            [['size' => '255'], 'SIZE'],
            [['size' => '2049'], 'SIZE'],
            [['size' => '512.5'], 'SIZE'],
            [['size' => '5e2'], 'SIZE'],
            [['foreground' => '#000'], 'COLOR'],
            [['foreground' => '#00000000'], 'COLOR'],
            [['foreground' => '#ffffff', 'background' => '#000000'], 'CONTRAST'],
            [['foreground' => '#777777'], 'CONTRAST'],
        ];
    }

    /** Keep trimmed UTF-8 URLs byte-for-byte, including internationalized hosts. */
    public function testInternationalUrlAndContrastBoundary(): void
    {
        $url = 'https://münchen.example/über?text=Grüße';
        $settings = (new QrValidator())->validate($this->input(['url' => ' ' . $url . ' ', 'foreground' => '#767676']));
        self::assertSame($url, $settings->url);
        self::assertSame('#767676', $settings->foreground);
    }

    /** Page QR codes use the regular validated PNG defaults. */
    public function testGeneratePngForApplicationData(): void
    {
        $png = (new QrGenerator())->generatePng('https://example.org/page');
        self::assertSame('image/png', $png->getMimeType());
        self::assertSame([512, 512], array_slice(getimagesizefromstring($png->getString()), 0, 2));
    }

    /** Check exact outer dimensions and actual module-aware whitespace at odd sizes. */
    #[DataProvider('sizes')]
    public function testDimensionsAndQuietZone(string $size): void
    {
        $generator = new QrGenerator();
        $settings = (new QrValidator())->validate($this->input(['size' => $size]));
        $png = $generator->generate($settings);
        $dimensions = getimagesizefromstring($png->getString());
        self::assertSame([(int) $size, (int) $size], array_slice($dimensions, 0, 2));
        $svg = $generator->generate((new QrValidator())->validate($this->input(['size' => $size, 'format' => 'svg'])));
        $xml = simplexml_load_string($svg->getString());
        self::assertSame($size . 'px', (string) $xml['width']);
        self::assertSame($size . 'px', (string) $xml['height']);
        self::assertGreaterThanOrEqual(2, $png->getMatrix()->getBlockSize());
        self::assertGreaterThanOrEqual(4 * $png->getMatrix()->getBlockSize(), $png->getMatrix()->getMarginLeft());
        self::assertEquals($png->getMatrix(), $svg->getMatrix());
        $this->assertQuietPixels($png);
    }

    /** Tests both bounds and non-divisible outer dimensions. */
    public static function sizes(): array
    {
        return [['256'], ['511'], ['512'], ['2048']];
    }

    /** Confirm the entire outer quiet-zone strip contains background pixels. */
    private function assertQuietPixels(ResultInterface $result): void
    {
        $image = imagecreatefromstring($result->getString());
        $margin = $result->getMatrix()->getMarginLeft();
        $background = imagecolorat($image, 0, 0);
        $color = imagecolorsforindex($image, $background);
        self::assertSame([255, 255, 255], [$color['red'], $color['green'], $color['blue']]);
        for ($y = 0; $y < $margin; $y++) {
            for ($x = 0; $x < imagesx($image); $x++) {
                self::assertSame($background, imagecolorat($image, $x, $y));
            }
        }
    }

    /** Known capacity and raster density failures must not become server errors. */
    public function testCapacityAndDensity(): void
    {
        foreach ([['url' => 'https://example.org/' . str_repeat('a', 1800), 'level' => 'H', 'size' => '2048'],
            ['url' => 'https://example.org/' . str_repeat('a', 900), 'level' => 'H', 'size' => '256']] as $input) {
            try {
                (new QrGenerator())->generate((new QrValidator())->validate($this->input($input)));
                self::fail('Expected an encoding error.');
            } catch (QrInputException $exception) {
                self::assertContains($exception->translationKey, ['CAPACITY', 'DENSITY']);
            }
        }
    }

    /** A decoder verifies the original payload for plain and colored PNG output. */
    public function testDecodedPayload(): void
    {
        self::assertTrue(class_exists(QrReader::class), 'Install the declared test-only QR decoder dependency.');
        foreach ([['foreground' => '#000000'], ['foreground' => '#123456'],
            ['url' => 'https://münchen.example/über?text=Grüße']] as $changes) {
            $settings = (new QrValidator())->validate($this->input($changes));
            $result = (new QrGenerator())->generate($settings);
            self::assertSame($settings->url, (new QrReader($result->getString(), QrReader::SOURCE_TYPE_BLOB))->text());
        }
    }

    /** Validate both axes, discard appended data and embed the same raster in SVG. */
    #[DataProvider('logoDimensions')]
    public function testLogoOutputAndCleanup(int $width, int $height): void
    {
        $path = $this->image($width, $height);
        $logos = new TestLogo();
        try {
            file_put_contents($path, 'UNTRUSTED_APPENDIX', FILE_APPEND);
            $upload = ['error' => UPLOAD_ERR_OK, 'tmp_name' => $path];
            $settings = (new QrValidator())->validate($this->input(['level' => 'H']));
            $png = (new QrGenerator($logos))->generate($settings, $upload);
            self::assertSame($settings->url, (new QrReader($png->getString(), QrReader::SOURCE_TYPE_BLOB))->text());
            $svg = (new QrGenerator($logos))->generate((new QrValidator())->validate($this->input(['level' => 'H', 'format' => 'svg'])), $upload);
            $this->assertEmbeddedLogo($svg->getString(), (int) floor($png->getMatrix()->getInnerSize() * 0.2));
            foreach ($logos->prepared as $temporary) {
                self::assertFileDoesNotExist($temporary);
            }
        } finally {
            unlink($path);
        }
    }

    /** Exercise tall, wide and square overlays. */
    public static function logoDimensions(): array
    {
        return [[10, 100], [100, 10], [100, 100]];
    }

    /** Embedded sanitized pixels must fit both axes and contain no original appendix. */
    private function assertEmbeddedLogo(string $svg, int $maxSide): void
    {
        $xml = simplexml_load_string($svg);
        $images = $xml->xpath('//*[local-name()="image"]');
        self::assertCount(1, $images);
        self::assertLessThanOrEqual($maxSide, (int) $images[0]['width']);
        self::assertLessThanOrEqual($maxSide, (int) $images[0]['height']);
        self::assertSame('data:image/png;base64,', substr((string) $images[0]['href'], 0, 22));
        $data = base64_decode(substr((string) $images[0]['href'], 22), true);
        self::assertStringNotContainsString('UNTRUSTED_APPENDIX', $data);
    }

    /** Failures in the writer cannot leave sanitized temporary images behind. */
    public function testCleanupOnWriterFailure(): void
    {
        $path = $this->image(40, 40);
        $logos = new TestLogo();
        try {
            $generator = new FailingGenerator($logos);
            $settings = (new QrValidator())->validate($this->input(['level' => 'H']));
            try {
                $generator->generate($settings, ['error' => UPLOAD_ERR_OK, 'tmp_name' => $path]);
                self::fail('Expected writer failure.');
            } catch (RuntimeException $exception) {
                self::assertSame('Test writer failure.', $exception->getMessage());
            }
            self::assertCount(1, $logos->prepared);
            self::assertFileDoesNotExist($logos->prepared[0]);
        } finally {
            unlink($path);
        }
    }

    /** Production code cannot accept a forged local path, even if it contains a PNG. */
    public function testForgedUploadPath(): void
    {
        $this->expectException(QrInputException::class);
        (new QrLogo())->upload(['error' => UPLOAD_ERR_OK, 'tmp_name' => __FILE__]);
    }

    /** Require H even when a forged frontend submits an otherwise valid logo. */
    public function testLogoRequiresHighCorrection(): void
    {
        $path = $this->image(40, 40);
        try {
            $settings = (new QrValidator())->validate($this->input());
            try {
                (new QrGenerator(new TestLogo()))->generate($settings, ['error' => UPLOAD_ERR_OK, 'tmp_name' => $path]);
                self::fail('A logo with correction M was accepted.');
            } catch (QrInputException $exception) {
                self::assertSame('LOGO_LEVEL', $exception->translationKey);
            }
        } finally {
            unlink($path);
        }
    }

    /** Exact byte/pixel bounds are accepted; complete decoding rejects corrupt headers. */
    public function testLogoBoundariesAndCorruption(): void
    {
        $path = $this->image(2048, 1);
        try {
            $bytes = filesize($path);
            file_put_contents($path, str_repeat('x', QrFields::MAX_LOGO_BYTES - $bytes), FILE_APPEND);
            clearstatcache(true, $path);
            $logos = new TestLogo();
            self::assertSame($path, $logos->upload(['error' => UPLOAD_ERR_OK, 'tmp_name' => $path]));
            file_put_contents($path, substr(file_get_contents($path), 0, 33));
            try {
                $logos->prepare($path, 100, '#ffffff');
                self::fail('Corrupt PNG header accepted.');
            } catch (QrInputException $exception) {
                self::assertSame('LOGO_TYPE', $exception->translationKey);
            }
        } finally {
            unlink($path);
        }
    }

    /** Real JPEG pixels are normalized to PNG before either writer sees them. */
    public function testJpegLogo(): void
    {
        $path = $this->image(20, 30);
        try {
            $source = imagecreatefrompng($path);
            imagejpeg($source, $path);
            $logos = new TestLogo();
            self::assertSame($path, $logos->upload(['error' => UPLOAD_ERR_OK, 'tmp_name' => $path]));
            $prepared = $logos->prepare($path, 50, '#ffffff');
            self::assertSame('image/png', mime_content_type($prepared));
            $logos->remove($prepared);
        } finally {
            unlink($path);
        }
    }

    /** Enforce PHP upload errors, byte size, pixel bounds and logo H coupling. */
    public function testUploadRestrictions(): void
    {
        $path = $this->image(2049, 1);
        try {
            $this->assertUploadError(['error' => UPLOAD_ERR_OK, 'tmp_name' => $path], 'LOGO_SIZE');
            $this->assertUploadError(['error' => UPLOAD_ERR_INI_SIZE], 'LOGO_SIZE');
            $this->assertUploadError(['error' => UPLOAD_ERR_PARTIAL], 'UPLOAD');
            $this->assertUploadError(['error' => [0]], 'UPLOAD');
            file_put_contents($path, '<svg/>');
            $this->assertUploadError(['error' => UPLOAD_ERR_OK, 'tmp_name' => $path, 'type' => 'image/png'], 'LOGO_TYPE');
            file_put_contents($path, str_repeat('a', QrFields::MAX_LOGO_BYTES + 1));
            $this->assertUploadError(['error' => UPLOAD_ERR_OK, 'tmp_name' => $path], 'LOGO_SIZE');
        } finally {
            unlink($path);
        }
    }

    /** Asserts a particular bounded-upload failure. */
    private function assertUploadError(array $upload, string $key): void
    {
        try {
            (new TestLogo())->upload($upload);
            self::fail('Invalid upload accepted.');
        } catch (QrInputException $exception) {
            self::assertSame($key, $exception->translationKey);
        }
    }

    /** Creates only a named, request-local test raster. */
    private function image(int $width, int $height): string
    {
        $path = tempnam(sys_get_temp_dir(), 'qr-test-');
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagepng($image, $path);
        return $path;
    }
}

/**
 * Controls upload-origin validation only for local test images.
 *
 * @package Clesson\QrCode
 * @subpackage Tests
 */
class TestLogo extends QrLogo
{
    /** Paths owned by this test's logo processor. */
    public array $prepared = [];

    /** Replaces PHP upload provenance with test-file provenance. */
    protected function isUploadedFile(string $path): bool
    {
        return is_file($path);
    }

    /** Tracks sanitized files to assert cleanup after rendering. */
    public function prepare(string $path, int $maxSide, string $background): string
    {
        $temporary = parent::prepare($path, $maxSide, $background);
        $this->prepared[] = $temporary;
        return $temporary;
    }
}

/**
 * Simulates a rendering failure after logo preparation.
 *
 * @package Clesson\QrCode
 * @subpackage Tests
 */
class FailingGenerator extends QrGenerator
{
    /** Fails at the precise boundary that requires temporary-file cleanup. */
    protected function write(QrRequest $settings, QrCode $qrCode, ?string $logoPath): ResultInterface
    {
        throw new RuntimeException('Test writer failure.');
    }
}
