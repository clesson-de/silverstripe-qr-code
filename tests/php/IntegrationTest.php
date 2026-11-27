<?php

declare(strict_types=1);

namespace Clesson\QrCode\Tests;

use Clesson\QrCode\Constant\QrFields;
use Clesson\QrCode\Controller\QrCodeController;
use Clesson\QrCode\Element\QrCodeElement;
use Clesson\QrCode\Helper\QrApp;
use Clesson\QrCode\Page\QrCodePage;
use DNADesign\Elemental\Models\BaseElement;
use Page;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\Session;
use SilverStripe\Core\ClassInfo;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Security\SecurityToken;
use SilverStripe\View\Requirements;
use SilverStripe\i18n\i18n;

/**
 * Exercise actual framework configuration, endpoint responses and templates.
 *
 * @package Clesson\QrCode
 * @subpackage Tests
 */
class IntegrationTest extends SapphireTest
{
    /** Build only SapphireTest's temporary database, never the consuming site's data. */
    protected $usesDatabase = true;

    /** Keep the controller current so SecurityToken resolves its anonymous session. */
    private function controller(): QrCodeController
    {
        $controller = new QrCodeController();
        $request = new HTTPRequest('GET', 'qr-code/config');
        $request->setSession(new Session([]));
        $controller->setRequest($request);
        $controller->pushCurrent();
        return $controller;
    }

    /** Anonymous bootstrap is localized and explicitly uncacheable. */
    public function testBootstrapAndMethods(): void
    {
        $controller = $this->controller();
        try {
            i18n::set_locale('de_DE');
            $response = $controller->configuration($controller->getRequest());
            $data = json_decode($response->getBody(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame('QR-Code erstellen', $data['labels']['generate']);
            self::assertNotEmpty($data['token']['value']);
            self::assertStringContainsString('no-store', $response->getHeader('Cache-Control'));
            self::assertSame('nosniff', $response->getHeader('X-Content-Type-Options'));
            $rejected = $controller->generate(new HTTPRequest('GET', 'qr-code/generate'));
            self::assertSame(405, $rejected->getStatusCode());
            self::assertSame('POST', $rejected->getHeader('Allow'));
        } finally {
            $controller->popCurrent();
        }
    }

    /** POST requires a token and produces correctly typed uncached binary downloads. */
    public function testGenerationAndCsrf(): void
    {
        $controller = $this->controller();
        try {
            self::assertSame(403, $controller->generate(new HTTPRequest('POST', 'qr-code/generate'))->getStatusCode());
            foreach (['png', 'svg'] as $format) {
                $request = $this->validRequest($format);
                $response = $controller->generate($request);
                self::assertSame(200, $response->getStatusCode(), $response->getBody());
                self::assertSame($format === 'png' ? 'image/png' : 'image/svg+xml', $response->getHeader('Content-Type'));
                self::assertSame('attachment; filename="qr-code.' . $format . '"', $response->getHeader('Content-Disposition'));
                self::assertStringContainsString('no-store', $response->getHeader('Cache-Control'));
            }
        } finally {
            $controller->popCurrent();
        }
    }

    /** Constructs a string-valued request protected by the current session token. */
    private function validRequest(string $format): HTTPRequest
    {
        $data = QrFields::defaults();
        $data['size'] = '512';
        $data['url'] = 'https://example.org/';
        $data['format'] = $format;
        $token = SecurityToken::inst();
        $data[$token->getName()] = $token->getValue();
        return new HTTPRequest('POST', 'qr-code/generate', [], $data);
    }

    /** Shared mount output contains no embedded session token or submitted data. */
    public function testSharedTemplate(): void
    {
        Requirements::clear();
        $html = (string) QrApp::render();
        self::assertStringContainsString('data-qr-code-app', $html);
        self::assertStringContainsString('qr-code/config', $html);
        self::assertStringNotContainsString('SecurityID', $html);
        self::assertStringContainsString('<noscript>', $html);
        self::assertArrayHasKey(QrCodePage::class, array_flip(ClassInfo::subclassesFor('Page')));
    }

    /** Invalid input and oversized bodies return explicit localized error shapes. */
    public function testErrorsAndRequestBounds(): void
    {
        $controller = $this->controller();
        try {
            $valid = $this->validRequest('png')->postVars();
            $invalid = new HTTPRequest('POST', 'qr-code/generate', [], array_replace($valid, ['url' => '/relative']));
            $response = $controller->generate($invalid);
            self::assertSame(422, $response->getStatusCode());
            $data = json_decode($response->getBody(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame('url', $data['error']['field']);
            self::assertSame('URL', $data['error']['code']);
            $oversized = $this->validRequest('png');
            $oversized->addHeader('Content-Length', (string) (QrFields::MAX_REQUEST_BYTES + 1));
            self::assertSame(413, $controller->generate($oversized)->getStatusCode());
        } finally {
            $controller->popCurrent();
        }
    }

    /** Generator page permissions are inherited rather than opened by the module. */
    public function testPagePermissionsAndDescription(): void
    {
        $page = QrCodePage::create();
        $base = Page::create();
        self::assertSame($base->canCreate(), $page->canCreate());
        self::assertSame($base->canEdit(), $page->canEdit());
        self::assertSame($base->canDelete(), $page->canDelete());
        i18n::set_locale('de_DE');
        self::assertStringContainsString('QR-Code', $page->i18n_classDescription());
    }

    /** The real manifest discovers the guarded element only under the actual base type. */
    public function testOptionalElementManifest(): void
    {
        if (!class_exists(BaseElement::class)) {
            self::assertFalse(class_exists(QrCodeElement::class));
            return;
        }
        self::assertContains(QrCodeElement::class, ClassInfo::subclassesFor(BaseElement::class));
        $element = QrCodeElement::create();
        self::assertNotEmpty($element->getType());
        self::assertStringContainsString('data-qr-code-app', (string) $element->getQrCodeApp());
    }
}
