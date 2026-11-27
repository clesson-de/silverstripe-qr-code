<?php

declare(strict_types=1);

namespace Clesson\QrCode\Service;

use BaconQrCode\Exception\WriterException;
use Clesson\QrCode\Constant\QrCorrection;
use Clesson\QrCode\Constant\QrFields;
use Clesson\QrCode\Constant\QrFormat;
use Clesson\QrCode\Exception\QrInputException;
use Endroid\QrCode\Bacon\MatrixFactory;
use Endroid\QrCode\Color\Color;
use Endroid\QrCode\Logo\Logo;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\Result\ResultInterface;
use Endroid\QrCode\Writer\SvgWriter;

/**
 * Renders exact-sized QR images with module-aware quiet zones.
 *
 * @package Clesson\QrCode
 * @subpackage Service
 */
class QrGenerator
{
    /** Accepts a request-local logo processor or the standard implementation. */
    public function __construct(private readonly QrLogo $logos = new QrLogo())
    {
    }

    /** Generates the selected format and always removes sanitized logo files. */
    public function generate(QrRequest $settings, mixed $upload = null): ResultInterface
    {
        $uploadPath = $this->logos->upload($upload);
        if ($uploadPath !== null && $settings->level !== QrCorrection::HIGH) {
            throw new QrInputException(QrFields::LEVEL, 'LOGO_LEVEL');
        }
        $qrCode = $this->qrCode($settings);
        $maxSide = (int) floor((new MatrixFactory())->create($qrCode)->getInnerSize() * QrFields::LOGO_RATIO);
        $logoPath = $uploadPath === null ? null : $this->logos->prepare($uploadPath, $maxSide, $settings->background);
        try {
            return $this->write($settings, $qrCode, $logoPath);
        } finally {
            if ($logoPath !== null) {
                $this->logos->remove($logoPath);
            }
        }
    }

    /** Generates a default PNG for trusted application data such as a page URL. */
    public function generatePng(string $data): ResultInterface
    {
        $input = QrFields::defaults();
        $input[QrFields::URL] = $data;
        $input[QrFields::SIZE] = (string) $input[QrFields::SIZE];
        return $this->generate((new QrValidator())->validate($input));
    }

    /** Creates the final geometry using the real encoded module count. */
    private function qrCode(QrRequest $settings): QrCode
    {
        $prototype = new QrCode(data: $settings->url, errorCorrectionLevel: QrCorrection::endroid($settings->level));
        $modules = $this->moduleCount($prototype);
        $blockSize = intdiv($settings->size, $modules + 2 * QrFields::QUIET_MODULES);
        if ($blockSize < QrFields::MIN_MODULE_PIXELS) {
            throw new QrInputException(QrFields::SIZE, 'DENSITY');
        }
        $margin = intdiv($settings->size - $modules * $blockSize, 2);
        return $this->sizedCode($settings, $settings->size - 2 * $margin, $margin);
    }

    /** Converts only known capacity failures into input errors. */
    private function moduleCount(QrCode $qrCode): int
    {
        try {
            return (new MatrixFactory())->create($qrCode)->getBlockCount();
        } catch (WriterException $exception) {
            if (!in_array($exception->getMessage(), ['Data too big', 'Data bits cannot fit in the QR code'], true)) {
                throw $exception;
            }
            throw new QrInputException(QrFields::URL, 'CAPACITY');
        }
    }

    /** Uses integer raster modules while keeping the requested outer size. */
    private function sizedCode(QrRequest $settings, int $innerSize, int $margin): QrCode
    {
        return new QrCode(
            data: $settings->url,
            errorCorrectionLevel: QrCorrection::endroid($settings->level),
            size: $innerSize,
            margin: $margin,
            roundBlockSizeMode: RoundBlockSizeMode::Margin,
            foregroundColor: $this->color($settings->foreground),
            backgroundColor: $this->color($settings->background),
        );
    }

    /** Converts a validated opaque color to endroid's value object. */
    private function color(string $hex): Color
    {
        return new Color(hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2)));
    }

    /** Writes both formats with the same bounded raster overlay, without punchout. */
    protected function write(QrRequest $settings, QrCode $qrCode, ?string $logoPath): ResultInterface
    {
        $writer = $settings->format === QrFormat::SVG ? new SvgWriter() : new PngWriter();
        $logo = $logoPath === null ? null : new Logo(path: $logoPath);
        $options = $settings->format === QrFormat::PNG ? [PngWriter::WRITER_OPTION_NUMBER_OF_COLORS => null] : [];
        return $writer->write($qrCode, $logo, options: $options);
    }
}
