<?php

declare(strict_types=1);

namespace Clesson\QrCode\Model;

use SilverStripe\ORM\DataObject;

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
        'VisitedAt' => 'Date/time',
        'IPAddress' => 'IP address',
        'UserAgent' => 'User agent',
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
}
