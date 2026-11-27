<?php

declare(strict_types=1);

namespace Clesson\QrCode\Element;

use Clesson\QrCode\Helper\QrApp;
use DNADesign\Elemental\Models\BaseElement;
use SilverStripe\ORM\FieldType\DBHTMLText;

// Keep the declaration top-level for Silverstripe's static class manifest.
if (!class_exists(BaseElement::class)) {
    return;
}

/**
 * Optional QR application element, following its owning page's access rules.
 *
 * @package Clesson\QrCode
 * @subpackage Element
 * @property-read DBHTMLText $QrCodeApp
 */
class QrCodeElement extends BaseElement
{
    /** Explicit table identity for the optional element. */
    private static string $table_name = 'QrCode_QrCodeElement';
    /** Human-readable element name. */
    private static string $singular_name = 'QR code generator';
    /** Human-readable plural name. */
    private static string $plural_name = 'QR code generators';
    /** Description in the element selection dialog. */
    private static string $class_description = 'Generate downloadable SVG and PNG QR codes.';
    /** The element only uses inherited inline-editable fields. */
    private static bool $inline_editable = true;
    /** Element picker icon. */
    private static string $icon = 'font-icon-block-file';

    /** Returns a translated badge label. */
    public function getType(): string
    {
        return _t(__CLASS__ . '.TYPE', 'QR code generator');
    }

    /** Returns a plain-text collapsed element summary. */
    public function getSummary(): string
    {
        return $this->getType();
    }

    /** Returns the same independent mount used by the page type. */
    public function getQrCodeApp(): DBHTMLText
    {
        return QrApp::render();
    }

    /** Preserves owning-page visibility and preview permissions. */
    public function canView($member = null): bool
    {
        return parent::canView($member);
    }

    /** Preserves Elemental's existing CMS creation permissions. */
    public function canCreate($member = null, $context = []): bool
    {
        return parent::canCreate($member, $context);
    }

    /** Preserves Elemental's owning-page editor permissions. */
    public function canEdit($member = null): bool
    {
        return parent::canEdit($member);
    }

    /** Preserves Elemental's existing deletion permissions. */
    public function canDelete($member = null): bool
    {
        return parent::canDelete($member);
    }
}
