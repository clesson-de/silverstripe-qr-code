<?php

declare(strict_types=1);

namespace Clesson\QrCode\Form;

use Clesson\QrCode\Service\QrGenerator;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\Forms\CompositeField;
use SilverStripe\Forms\LiteralField;

/**
 * A persisted checkbox with an on-demand PNG preview for the supplied data.
 *
 * @package Clesson\QrCode
 * @subpackage Form
 */
final class QRCodeField extends CompositeField
{
    /**
     * The checkbox uses $name as its persisted form field. The QR payload must
     * be supplied by the caller so this field remains usable with any record.
     */
    public function __construct(string $name, string $title, string $data, mixed $value = false)
    {
        $enabled = (bool) $value;
        $fields = [CheckboxField::create($name, $title, $enabled)];
        if ($enabled) {
            $png = Injector::inst()->create(QrGenerator::class)->generatePng($data);
            $src = 'data:image/png;base64,' . base64_encode($png->getString());
            $alt = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $fields[] = LiteralField::create(
                $name . '_Preview',
                '<img class="qr-code-field-preview" src="' . $src . '" alt="' . $alt . '" width="256" height="256">'
            );
        }

        parent::__construct($fields);
        $this->setName($name . '_QRCodeField');
    }
}
