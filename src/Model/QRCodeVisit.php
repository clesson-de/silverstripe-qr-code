<?php

declare(strict_types=1);

namespace Clesson\QrCode\Model;

use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Member;

/**
 * One visit to a tracked QR destination.
 *
 * @package Clesson\QrCode
 * @subpackage Model
 * @property string $VisitedAt
 * @property string $IPAddress
 * @property string $UserAgent
 * @property int $QRCodeID
 * @method TrackedQRCode QRCode()
 */
final class QRCodeVisit extends DataObject
{
    private static string $table_name = 'Clesson_QrCode_Model_QRCodeVisit';

    private static string $default_sort = 'ID ASC';

    private static array $db = [
        'VisitedAt' => 'DBDatetime',
        'IPAddress' => 'Varchar(45)',
        'UserAgent' => 'Varchar(512)',
    ];

    private static array $has_one = [
        'QRCode' => TrackedQRCode::class,
    ];

    private static array $indexes = [
        'VisitDate' => [
            'type' => 'index',
            'columns' => ['VisitedAt'],
        ],
    ];

    private static array $summary_fields = [
        'VisitedAt',
        'IPAddress',
        'UserAgent',
    ];

    /** Visit events are created by the public redirect endpoint, never manually. */
    public function canCreate($member = null, $context = []): bool
    {
        return false;
    }

    /** Keep visitor metadata view-only in CMS. */
    public function canEdit($member = null): bool
    {
        return false;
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
        $labels['VisitedAt'] = _t(__CLASS__ . '.VISITED_AT', 'Date/time');
        $labels['IPAddress'] = _t(__CLASS__ . '.IP_ADDRESS', 'IP address');
        $labels['UserAgent'] = _t(__CLASS__ . '.USER_AGENT', 'User agent');
        $labels['QRCode'] = _t(__CLASS__ . '.QR_CODE', 'QR code');
        $labels['ID'] = _t('Clesson\QrCode\Common.ID', 'ID');
        $labels['Created'] = _t('Clesson\QrCode\Common.CREATED', 'Created');
        $labels['LastEdited'] = _t('Clesson\QrCode\Common.LAST_EDITED', 'Last edited');
        return $labels;
    }

    /**
     * Only administrators may view QR code visits by default; extensions can change this.
     *
     * @param Member|null $member
     * @return bool
     */
    public function canView($member = null): bool
    {
        return parent::canView($member);
    }

    /**
     * Only administrators may delete QR code visits by default; extensions can change this.
     *
     * @param Member|null $member
     * @return bool
     */
    public function canDelete($member = null): bool
    {
        return parent::canDelete($member);
    }
}
