<?php

declare(strict_types=1);

namespace Clesson\QrCode\Helper;

use SilverStripe\Control\Director;
use SilverStripe\Model\ArrayData;
use SilverStripe\View\Requirements;
use SilverStripe\ORM\FieldType\DBHTMLText;

/**
 * One shared mount template and asset bundle for pages and content elements.
 *
 * @package Clesson\QrCode
 * @subpackage Helper
 */
final class QrApp
{
    /** Loads resources once per response and renders a token-free independent mount. */
    public static function render(): DBHTMLText
    {
        Requirements::javascript('clesson-de/silverstripe-qr-code:client/frontend/dist/bundle.js', ['defer' => true]);
        Requirements::css('clesson-de/silverstripe-qr-code:client/frontend/dist/bundle.css');
        return ArrayData::create([
            'ConfigUrl' => Director::baseURL() . 'qr-code/config',
            'Loading' => _t(__CLASS__ . '.LOADING', 'Loading QR code generator...'),
            'LoadError' => _t(__CLASS__ . '.LOAD_ERROR', 'The QR code generator could not be loaded. Reload the page to try again.'),
            'NoScript' => _t(__CLASS__ . '.NO_SCRIPT', 'Enable JavaScript to use the QR code generator.'),
        ])->renderWith('Clesson/QrCode/Includes/QrApp');
    }
}
