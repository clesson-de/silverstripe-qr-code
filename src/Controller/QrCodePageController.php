<?php

declare(strict_types=1);

namespace Clesson\QrCode\Controller;

use Clesson\QrCode\Helper\QrApp;
use PageController;
use SilverStripe\ORM\FieldType\DBHTMLText;

/**
 * Renders the generator inside the host site's normal page layout and access rules.
 *
 * @package Clesson\QrCode
 * @subpackage Controller
 * @property-read DBHTMLText $QrCodeApp
 */
class QrCodePageController extends PageController
{
    /** Returns the shared application mount without introducing public page actions. */
    public function getQrCodeApp(): DBHTMLText
    {
        return QrApp::render();
    }
}
