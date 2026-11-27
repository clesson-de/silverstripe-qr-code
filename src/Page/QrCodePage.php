<?php

declare(strict_types=1);

namespace Clesson\QrCode\Page;

use Clesson\QrCode\Controller\QrCodePageController;
use Page;

/**
 * A QR generator page independent of Elemental, using standard site permissions.
 *
 * @package Clesson\QrCode
 * @subpackage Page
 */
class QrCodePage extends Page
{
    /** Explicit table identity for the page subclass. */
    private static string $table_name = 'QrCode_QrCodePage';
    /** CMS page type description. */
    private static string $class_description = 'A public QR code generator with SVG and PNG downloads.';
    /** CMS page type icon. */
    private static string $icon_class = 'font-icon-block-file';
    /** Controller responsible for shared application rendering. */
    private static string $controller_name = QrCodePageController::class;

    /** Preserves the site's existing page visibility rules. */
    public function canView($member = null): bool
    {
        return parent::canView($member);
    }

    /** Allows creation only where the inherited CMS page permissions permit it. */
    public function canCreate($member = null, $context = []): bool
    {
        return parent::canCreate($member, $context);
    }

    /** Preserves the existing CMS editor permissions. */
    public function canEdit($member = null): bool
    {
        return parent::canEdit($member);
    }

    /** Preserves the existing CMS deletion permissions. */
    public function canDelete($member = null): bool
    {
        return parent::canDelete($member);
    }
}
