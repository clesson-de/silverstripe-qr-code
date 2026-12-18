<?php

declare(strict_types=1);

namespace Clesson\QrCode\Model;

use Clesson\QrCode\Exception\QrInputException;
use Clesson\QrCode\Form\QRCodeField;
use Clesson\QrCode\Service\QrValidator;
use SilverStripe\Control\Controller;
use SilverStripe\Control\Director;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridFieldConfig_RecordViewer;
use SilverStripe\Forms\ReadonlyField;
use SilverStripe\Forms\TextField;
use SilverStripe\Forms\UrlField;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Member;
use RuntimeException;

/**
 * A managed destination with an immutable public tracking token.
 *
 * @package Clesson\QrCode
 * @subpackage Model
 * @property string $Title
 * @property string $TargetURL
 * @property string $Token
 * @property bool $Enabled
 * @property int $RegistryID
 * @method QRCodeRegistry Registry()
 */
final class TrackedQRCode extends DataObject
{
    private static string $table_name = 'Clesson_QrCode_Model_TrackedQRCode';

    private static string $default_sort = 'ID ASC';

    private static array $db = [
        'Title' => 'Varchar(255)',
        'TargetURL' => 'Varchar(2048)',
        'Token' => 'Varchar(32)',
        'Enabled' => 'Boolean',
    ];

    private static array $has_one = [
        'Registry' => QRCodeRegistry::class,
    ];

    private static array $has_many = [
        'Visits' => QRCodeVisit::class . '.QRCode',
    ];

    private static array $indexes = [
        'UniqueToken' => [
            'type' => 'unique',
            'columns' => ['Token'],
        ],
    ];

    /** Ensures token values cannot collide at the database boundary. */
    protected function onBeforeWrite(): void
    {
        parent::onBeforeWrite();

        if ($this->isInDB()) {
            $stored = self::get()->byID($this->ID);
            if ($stored && $stored->Token !== '') {
                $this->Token = $stored->Token;
                return;
            }
        }

        if (!preg_match('/^[a-f0-9]{32}$/D', (string) $this->Token)
            || self::get()->filter('Token', $this->Token)->exclude('ID', $this->ID ?: 0)->exists()) {
            $this->Token = $this->newToken();
        }
    }

    /** Remove associated visitor metadata when the tracked destination is deleted. */
    protected function onBeforeDelete(): void
    {
        parent::onBeforeDelete();
        // removeAll() of a has_many list only clears the relation and would keep the visitor data.
        foreach ($this->Visits() as $visit) {
            $visit->delete();
        }
    }

    /** Validates the destination with the same strict HTTP(S) URL policy as QR generation. */
    public function validate(): ValidationResult
    {
        $result = parent::validate();
        if (trim((string) $this->Title) === '') {
            $result->addFieldError('Title', _t(__CLASS__ . '.TITLE_REQUIRED', 'Enter a name for this QR code.'));
        }
        try {
            $this->TargetURL = (new QrValidator())->validateUrl((string) $this->TargetURL);
        } catch (QrInputException) {
            $result->addFieldError(
                'TargetURL',
                _t(__CLASS__ . '.URL_INVALID', 'Enter a valid absolute HTTP(S) destination URL.'),
            );
        }
        return $result;
    }

    /** Provides the management fields and a QR preview only when enabled. */
    public function getCMSFields(): FieldList
    {
        $fields = parent::getCMSFields();
        $token = (string) $this->Token;
        if (!preg_match('/^[a-f0-9]{32}$/D', $token)) {
            $token = $this->newToken();
            $this->Token = $token;
        }

        $fields->removeByName(['Token', 'Enabled', 'TargetURL', 'Title', 'Visits']);
        $fields->addFieldsToTab('Root.Main', [
            TextField::create('Title', _t(__CLASS__ . '.TITLE', 'Name')),
            UrlField::create('TargetURL', _t(__CLASS__ . '.TARGET_URL', 'Destination URL')),
            ReadonlyField::create('Token', _t(__CLASS__ . '.TOKEN', 'Unique ID'), $token),
            ReadonlyField::create('TrackingURL', _t(__CLASS__ . '.TRACKING_URL', 'Tracking URL'), $this->getTrackingURL()),
            QRCodeField::create(
                'Enabled',
                _t(__CLASS__ . '.ENABLED', 'Active'),
                $this->getTrackingURL(),
                (bool) $this->Enabled,
            ),
        ]);
        if ($this->isInDB()) {
            $fields->addFieldToTab(
                'Root.Visits',
                GridField::create(
                    'Visits',
                    _t(__CLASS__ . '.VISITS', 'Visits'),
                    $this->Visits(),
                    GridFieldConfig_RecordViewer::create(),
                ),
            );
        }
        return $fields;
    }

    /** Returns the absolute public URL encoded in this record's QR code. */
    public function getTrackingURL(): string
    {
        $token = (string) $this->Token;
        if (!preg_match('/^[a-f0-9]{32}$/D', $token)) {
            $token = $this->newToken();
            $this->Token = $token;
        }
        return Director::absoluteURL(Controller::join_links('qr', $token));
    }

    /** Creates a cryptographically random 128-bit token represented by 32 hex characters. */
    private function newToken(): string
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $token = bin2hex(random_bytes(16));
            if (!self::get()->filter('Token', $token)->exists()) {
                return $token;
            }
        }
        throw new RuntimeException('Unable to allocate a unique QR tracking token.');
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
        $labels['Title'] = _t(__CLASS__ . '.TITLE', 'Name');
        $labels['TargetURL'] = _t(__CLASS__ . '.TARGET_URL', 'Destination URL');
        $labels['Token'] = _t(__CLASS__ . '.TOKEN', 'Unique ID');
        $labels['Enabled'] = _t(__CLASS__ . '.ENABLED', 'Active');
        $labels['Registry'] = _t(__CLASS__ . '.REGISTRY', 'QR code administration');
        $labels['Visits'] = _t(__CLASS__ . '.VISITS', 'Visits');
        $labels['ID'] = _t('Clesson\QrCode\Common.ID', 'ID');
        $labels['Created'] = _t('Clesson\QrCode\Common.CREATED', 'Created');
        $labels['LastEdited'] = _t('Clesson\QrCode\Common.LAST_EDITED', 'Last edited');
        return $labels;
    }

    /**
     * Only administrators may view tracked QR codes by default; extensions can change this.
     *
     * @param Member|null $member
     * @return bool
     */
    public function canView($member = null): bool
    {
        return parent::canView($member);
    }

    /**
     * Only administrators may edit tracked QR codes by default; extensions can change this.
     *
     * @param Member|null $member
     * @return bool
     */
    public function canEdit($member = null): bool
    {
        return parent::canEdit($member);
    }

    /**
     * Only administrators may create tracked QR codes by default; extensions can change this.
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
     * Only administrators may delete tracked QR codes by default; extensions can change this.
     *
     * @param Member|null $member
     * @return bool
     */
    public function canDelete($member = null): bool
    {
        return parent::canDelete($member);
    }
}
