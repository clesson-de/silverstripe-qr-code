<?php

declare(strict_types=1);

namespace Clesson\QrCode\Helper;

/**
 * Localized frontend and error messages.
 *
 * @package Clesson\QrCode
 * @subpackage Helper
 */
final class QrMessages
{
    /** Returns translated frontend interaction labels. */
    public static function labels(): array
    {
        return [
            'generate' => _t(__CLASS__ . '.GENERATE', 'Create QR code'),
            'generating' => _t(__CLASS__ . '.GENERATING', 'Creating QR code...'),
            'download' => _t(__CLASS__ . '.DOWNLOAD', 'Download QR code'),
            'preview' => _t(__CLASS__ . '.PREVIEW', 'Generated QR code preview'),
            'removeLogo' => _t(__CLASS__ . '.REMOVE_LOGO', 'Remove logo'),
            'scanHint' => _t(__CLASS__ . '.SCAN_HINT', 'Scan-test your code before distributing it. Logos and printing conditions can affect readability.'),
            'logoHint' => _t(__CLASS__ . '.LOGO_HINT', 'PNG/JPEG, at most 2 MiB and 2048 x 2048 pixels. Logos require error correction H.'),
            'sizeHint' => _t(__CLASS__ . '.SIZE_HINT', '256-2048 pixels including the quiet zone.'),
            'colorHint' => _t(__CLASS__ . '.COLOR_HINT', 'Use a dark foreground and a light background (contrast at least 4.5:1).'),
            'privacyHint' => _t(__CLASS__ . '.PRIVACY_HINT', 'Your URL and logo are sent to this website to generate the code, but are not permanently stored.'),
        ];
    }

    /** Returns translated validation and HTTP error messages. */
    public static function errors(): array
    {
        return self::inputErrors() + self::uploadErrors() + self::httpErrors();
    }

    /** Returns errors for submitted generator settings. */
    private static function inputErrors(): array
    {
        return [
            'INPUT' => _t(__CLASS__ . '.INPUT', 'Please check the submitted settings.'),
            'URL' => _t(__CLASS__ . '.URL', 'Enter an absolute HTTP(S) URL without credentials, spaces or control characters (at most 2048 UTF-8 bytes).'),
            'SIZE' => _t(__CLASS__ . '.SIZE', 'Choose a whole-number image size between 256 and 2048 pixels.'),
            'COLOR' => _t(__CLASS__ . '.COLOR', 'Choose a valid six-digit hexadecimal color.'),
            'CONTRAST' => _t(__CLASS__ . '.CONTRAST', 'The background must be lighter than the foreground with at least 4.5:1 contrast.'),
            'CAPACITY' => _t(__CLASS__ . '.CAPACITY', 'The URL is too long for this error correction level. Shorten the URL or lower the level when no logo is present.'),
            'DENSITY' => _t(__CLASS__ . '.DENSITY', 'Increase the image size: QR modules need at least two pixels each.'),
            'LOGO_LEVEL' => _t(__CLASS__ . '.LOGO_LEVEL', 'Logos require error correction H.'),
        ];
    }

    /** Returns errors for bounded raster uploads. */
    private static function uploadErrors(): array
    {
        return [
            'UPLOAD' => _t(__CLASS__ . '.UPLOAD', 'The logo upload failed. Please select the file again.'),
            'LOGO_SIZE' => _t(__CLASS__ . '.LOGO_SIZE', 'The logo must not exceed 2 MiB or 2048 x 2048 pixels.'),
            'LOGO_TYPE' => _t(__CLASS__ . '.LOGO_TYPE', 'Select a valid PNG or JPEG logo.'),
        ];
    }

    /** Returns errors for HTTP and client transport failures. */
    private static function httpErrors(): array
    {
        return [
            'METHOD' => _t(__CLASS__ . '.METHOD', 'This HTTP method is not allowed.'),
            'CSRF' => _t(__CLASS__ . '.CSRF', 'Your session has expired. Reload the page and try again.'),
            'SERVER' => _t(__CLASS__ . '.SERVER', 'The QR code could not be created. Please try again later.'),
            'NETWORK' => _t(__CLASS__ . '.NETWORK', 'The request failed. Check your connection and try again.'),
            'RESPONSE' => _t(__CLASS__ . '.RESPONSE', 'The server returned an unexpected response.'),
        ];
    }
}
