<?php

declare(strict_types=1);

namespace Clesson\QrCode\Model;

use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridFieldConfig_RecordEditor;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Member;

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

    private static string $default_sort = 'ID ASC';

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

    /**
     * Returns the translated labels of all fields and relations.
     *
     * @param bool $includerelations
     * @return array<string, string>
     */
    public function fieldLabels($includerelations = true): array
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['Title'] = _t(__CLASS__ . '.FIELD_TITLE', 'Title');
        $labels['Codes'] = _t(__CLASS__ . '.CODES', 'Tracked QR codes');
        $labels['ID'] = _t('Clesson\QrCode\Common.ID', 'ID');
        $labels['Created'] = _t('Clesson\QrCode\Common.CREATED', 'Created');
        $labels['LastEdited'] = _t('Clesson\QrCode\Common.LAST_EDITED', 'Last edited');
        return $labels;
    }

    /**
     * Only administrators may view the QR code administration record by default; extensions can change this.
     *
     * @param Member|null $member
     * @return bool
     */
    public function canView($member = null): bool
    {
        return parent::canView($member);
    }

    /**
     * Only administrators may edit the QR code administration record by default; extensions can change this.
     *
     * @param Member|null $member
     * @return bool
     */
    public function canEdit($member = null): bool
    {
        return parent::canEdit($member);
    }

    /**
     * Only administrators may create the QR code administration record by default; extensions can change this.
     *
     * @param Member|null $member
     * @param array $context
     * @return bool
     */
    public function canCreate($member = null, $context = []): bool
    {
        return parent::canCreate($member, $context);
    }

    /**
     * Only administrators may delete the QR code administration record by default; extensions can change this.
     *
     * @param Member|null $member
     * @return bool
     */
    public function canDelete($member = null): bool
    {
        return parent::canDelete($member);
    }
}
