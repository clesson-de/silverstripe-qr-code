<?php

declare(strict_types=1);

namespace Clesson\QrCode\Extension;

use Clesson\QrCode\Form\QRCodeField;
use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\Core\Extension;
use SilverStripe\Forms\FieldList;

/**
 * Adds an opt-in QR code to supported CMS pages.
 *
 * @package Clesson\QrCode
 * @subpackage Extension
 * @property SiteTree|PageQRCodeExtension $owner
 */
final class PageQRCodeExtension extends Extension
{
    private static array $db = [
        'QRCodeEnabled' => 'Boolean',
    ];

    /** Do not expose QR functionality on error or redirector pages. */
    public static function supportsPage(SiteTree $page): bool
    {
        foreach ([
            'SilverStripe\\CMS\\Model\\ErrorPage',
            'SilverStripe\\ErrorPage\\ErrorPage',
            'ErrorPage',
            'SilverStripe\\CMS\\Model\\RedirectorPage',
        ] as $excludedClass) {
            if (is_a($page, $excludedClass)) {
                return false;
            }
        }
        return true;
    }

    /** Adds the checkbox and generates a preview only after it has been enabled. */
    public function updateCMSFields(FieldList $fields): void
    {
        $fields->removeByName(['QRCodeEnabled_QRCodeField', 'QRCodeEnabled']);

        if (!self::supportsPage($this->owner)) {
            return;
        }

        $fields->addFieldToTab(
            'Root.Main',
            QRCodeField::create(
                'QRCodeEnabled',
                _t(__CLASS__ . '.FIELD_TITLE', 'Enable QR code'),
                $this->owner->AbsoluteLink(),
                (bool) $this->owner->QRCodeEnabled,
            ),
        );
    }
}
