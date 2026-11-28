<?php

declare(strict_types=1);

namespace Clesson\QrCode\Model;

use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridFieldConfig_RecordEditor;
use SilverStripe\ORM\DataObject;

/**
 * Single CMS record that owns all tracked QR codes.
 *
 * @package Clesson\QrCode
 * @subpackage Model
 * @property string $Title
 */
final class QRCodeRegistry extends DataObject
{
    private static string $table_name = 'Clesson_QrCode_Model_QRCodeRegistry';

    private static array $db = [
        'Title' => 'Varchar(255)',
    ];

    private static array $has_many = [
        'Codes' => TrackedQRCode::class . '.Registry',
    ];

    /** Presents QR-code records inside the single-record administration section. */
    public function getCMSFields(): FieldList
    {
        $fields = parent::getCMSFields();
        $fields->addFieldToTab(
            'Root.Codes',
            GridField::create(
                'Codes',
                _t(__CLASS__ . '.CODES', 'Tracked QR codes'),
                $this->Codes(),
                GridFieldConfig_RecordEditor::create(),
            ),
        );
        return $fields;
    }
}
