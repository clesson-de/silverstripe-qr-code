<?php

declare(strict_types=1);

namespace Clesson\QrCode\Controller;

use Clesson\QrCode\Exception\QrInputException;
use Clesson\QrCode\Model\QRCodeVisit;
use Clesson\QrCode\Model\TrackedQRCode;
use Clesson\QrCode\Service\QrGenerator;
use Clesson\QrCode\Service\QrValidator;
use SilverStripe\Control\Controller;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\ORM\FieldType\DBDatetime;
use Throwable;

/**
 * Logs access to enabled QR records and redirects to their validated destination.
 *
 * @package Clesson\QrCode
 * @subpackage Controller
 */
final class TrackedQRCodeController extends Controller
{
    private static array $allowed_actions = [
        'index',
    ];

    /** Records a visit and issues a temporary redirect to the destination. */
    public function index(HTTPRequest $request): HTTPResponse
    {
        if ($request->httpMethod() !== 'GET') {
            $response = new HTTPResponse('', 405);
            $response->addHeader('Allow', 'GET');
            return $response;
        }

        $token = (string) $request->param('Token');
        if (!preg_match('/^[a-f0-9]{32}$/D', $token)) {
            return new HTTPResponse('', 404);
        }
        $qrCode = TrackedQRCode::get()->filter([
            'Token' => $token,
            'Enabled' => 1,
        ])->first();
        if (!$qrCode || !$this->isValidTarget($qrCode->TargetURL)) {
            return new HTTPResponse('', 404);
        }

        try {
            QRCodeVisit::create([
                'QRCodeID' => $qrCode->ID,
                'VisitedAt' => DBDatetime::now()->getValue(),
                'IPAddress' => $request->getIP(),
                'UserAgent' => substr(
                    preg_replace('/[^\x20-\x7e]/', '?', (string) $request->getHeader('User-Agent')),
                    0,
                    512,
                ),
            ])->write();

            $response = new HTTPResponse('', 302);
            $response->addHeader('Location', $qrCode->TargetURL);
            $response->addHeader('Cache-Control', 'no-store, private');
            $response->addHeader('X-Content-Type-Options', 'nosniff');
            return $response;
        } catch (Throwable $exception) {
            Injector::inst()->get(\Psr\Log\LoggerInterface::class)->error(
                'Tracked QR visit could not be recorded.',
                ['exceptionType' => $exception::class],
            );
            return new HTTPResponse('The tracked QR code could not be processed.', 500);
        }
    }

    /** Rejects legacy or tampered database destinations as well as invalid input. */
    private function isValidTarget(string $url): bool
    {
        try {
            $input = \Clesson\QrCode\Constant\QrFields::defaults();
            $input[\Clesson\QrCode\Constant\QrFields::URL] = $url;
            (new QrValidator())->validate($input);
            return true;
        } catch (QrInputException) {
            return false;
        }
    }
}
