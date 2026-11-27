<?php

declare(strict_types=1);

namespace Clesson\QrCode\Extension;

use Clesson\QrCode\Exception\QrInputException;
use Clesson\QrCode\Service\QrGenerator;
use Psr\Log\LoggerInterface;
use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Core\Extension;
use SilverStripe\Core\Injector\Injector;
use Throwable;

/**
 * Serves enabled page QR codes as uncached PNG responses.
 *
 * @package Clesson\QrCode
 * @subpackage Extension
 */
final class PageQRCodeControllerExtension extends Extension
{
    private static array $allowed_actions = [
        'qrCode',
    ];

    private static array $url_handlers = [
        'qr-code' => 'qrCode',
    ];

    /** Returns the page's QR image at /page-url/qr-code. */
    public function qrCode(HTTPRequest $request): HTTPResponse
    {
        $page = $this->owner->data();
        if (!$page instanceof SiteTree || !PageQRCodeExtension::supportsPage($page) || !(bool) $page->QRCodeEnabled) {
            return $this->response('', 404);
        }
        if (!$page->canView()) {
            return $this->response('', 403);
        }
        if ($request->httpMethod() !== 'GET') {
            $response = $this->response('', 405);
            $response->addHeader('Allow', 'GET');
            return $response;
        }

        try {
            $png = Injector::inst()->create(QrGenerator::class)->generatePng($page->AbsoluteLink());
        } catch (QrInputException) {
            return $this->response('The page QR code cannot be generated.', 422);
        } catch (Throwable $exception) {
            Injector::inst()->get(LoggerInterface::class)->error(
                'Page QR code generation failed.',
                ['exceptionType' => $exception::class],
            );
            return $this->response('The page QR code could not be generated.', 500);
        }

        $response = $this->response($png->getString(), 200);
        $response->addHeader('Content-Type', 'image/png');
        $response->addHeader('Content-Disposition', 'inline; filename="qr-code.png"');
        return $response;
    }

    /** Keeps both image and non-image responses private and resistant to sniffing. */
    private function response(string $body, int $status): HTTPResponse
    {
        $response = new HTTPResponse($body, $status);
        $response->addHeader('Cache-Control', 'no-store, private');
        $response->addHeader('X-Content-Type-Options', 'nosniff');
        return $response;
    }
}
