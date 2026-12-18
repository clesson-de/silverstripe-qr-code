<?php

declare(strict_types=1);

namespace Clesson\QrCode\Admin;

use Clesson\QrCode\Model\QRCodeRegistry;
use SilverStripe\Admin\SingleRecordAdmin;
use SilverStripe\ORM\DataObject;

/**
 * Single-record admin dashboard for tracked QR codes.
 *
 * @package Clesson\QrCode
 * @subpackage Admin
 */
final class QRCodeAdmin extends SingleRecordAdmin
{
    private static string $url_segment = 'qr-codes';

    private static string $menu_title = 'QR codes';

    private static string $menu_icon = 'clesson-de/silverstripe-qr-code:client/images/qr-menu.png';

    /** Used only when the image of $menu_icon is not available. */
    private static string $menu_icon_class = 'font-icon-link';

    private static int $menu_priority = 2;

    private static string $model_class = QRCodeRegistry::class;

    /** Persist the singleton before form scaffolding so related records can be added immediately. */
    protected function getSingleRecord(): ?DataObject
    {
        $record = parent::getSingleRecord();
        if ($record && !$record->isInDB()) {
            $record->Title = _t(QRCodeRegistry::class . '.TITLE', 'QR code tracking');
            $record->write();
        }
        return $record;
    }
}
