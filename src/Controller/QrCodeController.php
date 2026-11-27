<?php

declare(strict_types=1);

namespace Clesson\QrCode\Controller;

use Clesson\QrCode\Constant\QrCorrection;
use Clesson\QrCode\Constant\QrFields;
use Clesson\QrCode\Constant\QrFormat;
use Clesson\QrCode\Exception\QrInputException;
use Clesson\QrCode\Helper\QrMessages;
use Clesson\QrCode\Service\QrGenerator;
use Clesson\QrCode\Service\QrValidator;
use SilverStripe\Control\Controller;
use SilverStripe\Control\Director;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Security\SecurityToken;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Public, same-origin endpoints; generation requires a valid anonymous-session CSRF token.
 *
 * @package Clesson\QrCode
 * @subpackage Controller
 */
class QrCodeController extends Controller
{
    /** Explicitly permits anonymous access only to bootstrap and generation. */
    private static array $allowed_actions = ['configuration', 'generate'];

    /** Uses a non-conflicting handler name for the framework's config() method. */
    private static array $url_handlers = ['config' => 'configuration', 'generate' => 'generate'];

    /** Returns uncached localized configuration. URL example: /qr-code/config. */
    public function configuration(HTTPRequest $request): HTTPResponse
    {
        if ($request->httpMethod() !== 'GET') {
            return $this->methodError('GET');
        }
        $token = SecurityToken::inst();
        return $this->json([
            'generateUrl' => Director::baseURL() . 'qr-code/generate',
            'token' => ['name' => $token->getName(), 'value' => $token->getValue()],
            'defaults' => QrFields::defaults(),
            'limits' => QrFields::limits(),
            'fields' => QrFields::options(),
            'formats' => QrFormat::options(),
            'levels' => QrCorrection::options(),
            'labels' => QrMessages::labels(),
            'errors' => QrMessages::errors(),
        ]);
    }

    /** Returns a binary image or explicit JSON error. URL example: /qr-code/generate. */
    public function generate(HTTPRequest $request): HTTPResponse
    {
        if ($error = $this->requestError($request)) {
            return $error;
        }
        try {
            return $this->image($request);
        } catch (QrInputException $exception) {
            return $this->error($exception->translationKey, 422, $exception->field);
        } catch (Throwable $exception) {
            $this->logFailure($exception);
            return $this->error('SERVER', 500);
        }
    }

    /** Checks method, request size and session token before processing uploads. */
    private function requestError(HTTPRequest $request): ?HTTPResponse
    {
        if ($request->httpMethod() !== 'POST') {
            return $this->methodError('POST');
        }
        if ((int) $request->getHeader('Content-Length') > QrFields::MAX_REQUEST_BYTES) {
            return $this->error('LOGO_SIZE', 413, QrFields::LOGO);
        }
        if (!SecurityToken::inst()->checkRequest($request)) {
            return $this->error('CSRF', 403);
        }
        return null;
    }

    /** Validates before rendering, returning a safe filename and correct MIME type. */
    private function image(HTTPRequest $request): HTTPResponse
    {
        $settings = (new QrValidator())->validate($request->postVars());
        $result = Injector::inst()->create(QrGenerator::class)->generate($settings, $request->postVar(QrFields::LOGO));
        $response = $this->headers(new HTTPResponse($result->getString()));
        $response->addHeader('Content-Type', $result->getMimeType());
        $response->addHeader('Content-Disposition', 'attachment; filename="qr-code.' . $settings->format . '"');
        return $response;
    }

    /** Returns a localized, machine-readable error without echoing user input. */
    private function error(string $key, int $status, ?string $field = null): HTTPResponse
    {
        $message = QrMessages::errors()[$key];
        return $this->json(['error' => ['code' => $key, 'message' => $message, 'field' => $field]], $status);
    }

    /** Rejects unsupported methods with the appropriate Allow header. */
    private function methodError(string $allowed): HTTPResponse
    {
        $response = $this->error('METHOD', 405);
        $response->addHeader('Allow', $allowed);
        return $response;
    }

    /** Encodes JSON responses with explicit failure on invalid serialization. */
    private function json(array $data, int $status = 200): HTTPResponse
    {
        $response = $this->headers(new HTTPResponse(json_encode($data, JSON_THROW_ON_ERROR), $status));
        $response->addHeader('Content-Type', 'application/json; charset=utf-8');
        return $response;
    }

    /** Prevents token/image caching and browser MIME sniffing on all responses. */
    private function headers(HTTPResponse $response): HTTPResponse
    {
        $response->addHeader('Cache-Control', 'no-store, private');
        $response->addHeader('X-Content-Type-Options', 'nosniff');
        return $response;
    }

    /** Logs only the failure type; library exception messages can contain private input. */
    private function logFailure(Throwable $exception): void
    {
        Injector::inst()->get(LoggerInterface::class)->error(
            'QR code generation failed.',
            ['exceptionType' => $exception::class],
        );
    }
}
