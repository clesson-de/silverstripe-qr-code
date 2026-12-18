<?php

declare(strict_types=1);

use SilverStripe\CMS\Controllers\ContentController;

/**
 * Global base controller for running the tests without a project.
 *
 * Installed only by the module's own require-dev (path repository).
 *
 * @package Clesson\QrCode
 * @subpackage Tests
 */
class PageController extends ContentController
{
}
