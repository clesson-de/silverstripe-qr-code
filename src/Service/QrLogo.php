<?php

declare(strict_types=1);

namespace Clesson\QrCode\Service;

use Clesson\QrCode\Constant\QrFields;
use Clesson\QrCode\Exception\QrInputException;
use GdImage;
use RuntimeException;

/**
 * Validates real uploads and creates bounded, metadata-free temporary PNG logos.
 *
 * @package Clesson\QrCode
 * @subpackage Service
 */
class QrLogo
{
    /** Validates upload metadata before returning a trusted local upload path. */
    public function upload(mixed $upload): ?string
    {
        if ($upload === null) {
            return null;
        }
        if (!is_array($upload) || !isset($upload['error']) || !is_int($upload['error'])) {
            throw new QrInputException(QrFields::LOGO, 'UPLOAD');
        }
        if ($upload['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        $this->checkUploadError($upload['error']);
        return $this->uploadedPath($upload);
    }

    /** Maps PHP upload failures to explicit user-facing errors. */
    private function checkUploadError(int $error): void
    {
        if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new QrInputException(QrFields::LOGO, 'LOGO_SIZE');
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new QrInputException(QrFields::LOGO, 'UPLOAD');
        }
    }

    /** Requires a genuine PHP upload, not a client-supplied filesystem path. */
    private function uploadedPath(array $upload): string
    {
        $path = $upload['tmp_name'] ?? null;
        if (!is_string($path) || !$this->isUploadedFile($path)) {
            throw new QrInputException(QrFields::LOGO, 'UPLOAD');
        }
        $bytes = filesize($path);
        if ($bytes === false || $bytes === 0 || $bytes > QrFields::MAX_LOGO_BYTES) {
            throw new QrInputException(QrFields::LOGO, 'LOGO_SIZE');
        }
        $this->dimensions($path);
        return $path;
    }

    /** Isolates PHP's upload-origin check for controlled test fixtures. */
    protected function isUploadedFile(string $path): bool
    {
        return is_uploaded_file($path);
    }

    /** Checks actual MIME signature and dimensions before image decoding. */
    private function dimensions(string $path): array
    {
        $mime = mime_content_type($path);
        $dimensions = @getimagesize($path);
        if (!in_array($mime, ['image/png', 'image/jpeg'], true) || $dimensions === false
            || ($dimensions['mime'] ?? null) !== $mime) {
            throw new QrInputException(QrFields::LOGO, 'LOGO_TYPE');
        }
        if ($dimensions[0] < 1 || $dimensions[1] < 1
            || max($dimensions[0], $dimensions[1]) > QrFields::MAX_LOGO_DIMENSION) {
            throw new QrInputException(QrFields::LOGO, 'LOGO_SIZE');
        }
        return $dimensions;
    }

    /** Resamples the trusted upload into a bounded PNG on the QR background. */
    public function prepare(string $path, int $maxSide, string $background): string
    {
        $dimensions = $this->dimensions($path);
        $data = file_get_contents($path);
        $source = $data === false ? false : @imagecreatefromstring($data);
        if ($source === false) {
            throw new QrInputException(QrFields::LOGO, 'LOGO_TYPE');
        }
        return $this->resample($source, $dimensions, $maxSide, $background);
    }

    /** Fits both axes proportionally so tall logos cannot exceed the overlay. */
    private function resample(GdImage $source, array $dimensions, int $maxSide, string $background): string
    {
        $ratio = min($maxSide / $dimensions[0], $maxSide / $dimensions[1]);
        $width = max(1, (int) floor($dimensions[0] * $ratio));
        $height = max(1, (int) floor($dimensions[1] * $ratio));
        $image = imagecreatetruecolor($width, $height);
        if ($image === false) {
            throw new RuntimeException('Cannot allocate logo image.');
        }
        $this->paint($image, $background);
        if (!imagecopyresampled($image, $source, 0, 0, 0, 0, $width, $height, $dimensions[0], $dimensions[1])) {
            throw new RuntimeException('Cannot resample logo image.');
        }
        return $this->save($image);
    }

    /** Places transparent input pixels over the selected background color. */
    private function paint(GdImage $image, string $background): void
    {
        $color = imagecolorallocate(
            $image,
            hexdec(substr($background, 1, 2)),
            hexdec(substr($background, 3, 2)),
            hexdec(substr($background, 5, 2)),
        );
        if ($color === false || !imagefill($image, 0, 0, $color)) {
            throw new RuntimeException('Cannot paint logo background.');
        }
    }

    /** Writes only sanitized pixels and removes incomplete output on failure. */
    private function save(GdImage $image): string
    {
        $path = $this->temporaryPath();
        $written = false;
        try {
            $written = imagepng($image, $path);
            if (!$written) {
                throw new RuntimeException('Cannot write temporary logo file.');
            }
            return $path;
        } finally {
            if (!$written) {
                $this->remove($path);
            }
        }
    }

    /** Allocates a unique private file in PHP's configured temporary directory. */
    private function temporaryPath(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'qr-logo-');
        if ($path === false) {
            throw new RuntimeException('Cannot create temporary logo file.');
        }
        return $path;
    }

    /** Deletes only the temporary logo owned by this generation request. */
    public function remove(string $path): void
    {
        if (!unlink($path)) {
            throw new RuntimeException('Cannot remove temporary logo file.');
        }
    }
}
