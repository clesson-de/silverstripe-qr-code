<?php

declare(strict_types=1);

namespace Clesson\QrCode\Tests;

use Clesson\QrCode\Constant\QrFields;
use Clesson\QrCode\Controller\QrCodeController;
use Clesson\QrCode\Controller\TrackedQRCodeController;
use Clesson\QrCode\Element\QrCodeElement;
use Clesson\QrCode\Extension\PageQRCodeExtension;
use Clesson\QrCode\Form\QRCodeField;
use Clesson\QrCode\Helper\QrApp;
use Clesson\QrCode\Model\QRCodeRegistry;
use Clesson\QrCode\Model\QRCodeVisit;
use Clesson\QrCode\Model\TrackedQRCode;
use Clesson\QrCode\Page\QrCodePage;
use DNADesign\Elemental\Models\BaseElement;
use Page;
use PageController;
use SilverStripe\Admin\LeftAndMain;
use SilverStripe\Admin\SingleRecordAdmin;
use SilverStripe\CMS\Model\RedirectorPage;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\Session;
use SilverStripe\Core\ClassInfo;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\Forms\LiteralField;
use SilverStripe\ORM\DB;
use SilverStripe\ORM\DataObject;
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

    /** The reusable field persists its checkbox and only renders enabled PNGs. */
    public function testQRCodeFieldPreviewIsOptIn(): void
    {
        $disabled = QRCodeField::create('QRCodeEnabled', 'Enable QR code', 'https://example.org/page', false);
        self::assertCount(1, $disabled->getChildren());

        $enabled = QRCodeField::create('QRCodeEnabled', 'Enable QR code', 'https://example.org/page', true);
        self::assertCount(2, $enabled->getChildren());
        $preview = $enabled->getChildren()->fieldByName('QRCodeEnabled_Preview');
        self::assertInstanceOf(LiteralField::class, $preview);
        self::assertStringContainsString('data:image/png;base64,', $preview->getContent());
    }

    /** Normal pages expose a direct PNG action only while their checkbox is active. */
    public function testPageQRCodeAction(): void
    {
        $page = Page::create();
        $page->URLSegment = 'qr-code-action-test';
        $page->QRCodeEnabled = true;
        $page->write();
        $page->publishSingle();

        $controller = new PageController($page);
        $request = new HTTPRequest('GET', $page->Link('qr-code'));
        $response = $controller->qrCode($request);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('image/png', $response->getHeader('Content-Type'));
        self::assertStringStartsWith("\x89PNG\r\n\x1a\n", $response->getBody());
        self::assertStringContainsString('no-store', $response->getHeader('Cache-Control'));

        $page->QRCodeEnabled = false;
        $disabledResponse = $controller->qrCode($request);
        self::assertSame(404, $disabledResponse->getStatusCode());
    }

    /** Error/redirect pages are excluded from the reusable page extension. */
    public function testExcludedPageTypes(): void
    {
        self::assertFalse(PageQRCodeExtension::supportsPage(RedirectorPage::create()));
        $page = Page::create();
        self::assertTrue(PageQRCodeExtension::supportsPage($page));
        $fields = $page->getCMSFields();
        self::assertInstanceOf(CheckboxField::class, $fields->getDataFields()['QRCodeEnabled']);
        self::assertInstanceOf(QRCodeField::class, $fields->fieldByName('Root.Main.QRCodeEnabled_QRCodeField'));
        $page->extend('updateCMSFields', $fields);
        self::assertInstanceOf(CheckboxField::class, $fields->getDataFields()['QRCodeEnabled']);
        self::assertNull(RedirectorPage::create()->getCMSFields()->dataFieldByName('QRCodeEnabled'));
        if (class_exists('ErrorPage')) {
            self::assertFalse(PageQRCodeExtension::supportsPage(\ErrorPage::create()));
            self::assertNull(\ErrorPage::create()->getCMSFields()->dataFieldByName('QRCodeEnabled'));
        }
    }

    /** The single-record CMS section manages multiple related tracked QR records. */
    public function testTrackedQRCodeAdminAndUniqueTokens(): void
    {
        self::assertTrue(is_subclass_of(\Clesson\QrCode\Admin\QRCodeAdmin::class, SingleRecordAdmin::class));
        self::assertStringContainsString('qr-menu.png', LeftAndMain::menu_icon_for_class(\Clesson\QrCode\Admin\QRCodeAdmin::class));
        self::assertSame('Clesson_QrCode_Model_QRCodeRegistry', DataObject::getSchema()->tableName(QRCodeRegistry::class));
        self::assertSame('Clesson_QrCode_Model_TrackedQRCode', DataObject::getSchema()->tableName(TrackedQRCode::class));
        self::assertSame('Clesson_QrCode_Model_QRCodeVisit', DataObject::getSchema()->tableName(QRCodeVisit::class));
        $registry = QRCodeRegistry::create(['Title' => 'QR tracking']);
        $registry->write();
        $qrCode = TrackedQRCode::create([
            'Title' => 'Campaign',
            'TargetURL' => 'https://example.org/campaign',
            'RegistryID' => $registry->ID,
        ]);
        $trackingURL = $qrCode->getTrackingURL();
        self::assertMatchesRegularExpression('~/qr/[a-f0-9]{32}$~', $trackingURL);
        $qrCode->write();
        self::assertSame(32, strlen($qrCode->Token));

        $duplicateToken = TrackedQRCode::create([
            'Title' => 'Duplicate token',
            'TargetURL' => 'https://example.org/other',
            'RegistryID' => $registry->ID,
            'Token' => $qrCode->Token,
        ]);
        $duplicateToken->write();
        self::assertNotSame($qrCode->Token, $duplicateToken->Token);
        self::assertSame(32, strlen($duplicateToken->Token));
        self::assertNotNull($registry->getCMSFields()->fieldByName('Root.Codes'));
    }

    /** Destination validation must not depend on unrelated generator defaults. */
    public function testTrackedQRCodeTargetValidation(): void
    {
        $qrCode = TrackedQRCode::create([
            'Title' => 'Campaign',
            'TargetURL' => '  https://www.google.de  ',
        ]);
        self::assertTrue($qrCode->validate()->isValid());
        self::assertSame('https://www.google.de', $qrCode->TargetURL);

        foreach (['/relative', 'javascript:alert(1)', 'https://example.org/a b', ''] as $invalid) {
            $qrCode->TargetURL = $invalid;
            $result = $qrCode->validate();
            self::assertFalse($result->isValid(), $invalid);
            self::assertContains('TargetURL', array_column($result->getMessages(), 'fieldName'));
        }
    }

    /** Public token requests record visitor metadata and redirect only while active. */
    public function testTrackedQRCodeVisitAndRedirect(): void
    {
        $registry = QRCodeRegistry::create(['Title' => 'QR tracking']);
        $registry->write();
        $qrCode = TrackedQRCode::create([
            'Title' => 'Campaign',
            'TargetURL' => 'https://www.google.de',
            'RegistryID' => $registry->ID,
            'Enabled' => true,
        ]);
        $token = $qrCode->getTrackingURL();
        $token = substr($token, strrpos($token, '/') + 1);
        $qrCode->write();

        $request = new HTTPRequest('GET', 'qr/' . $token);
        $request->setRouteParams(['Token' => $token]);
        $request->setIP('192.0.2.15');
        $request->addHeader('User-Agent', 'QR test visitor');
        $controller = new TrackedQRCodeController();
        $response = $controller->index($request);
        self::assertSame(302, $response->getStatusCode());
        self::assertSame('https://www.google.de', $response->getHeader('Location'));

        $visit = QRCodeVisit::get()->filter('QRCodeID', $qrCode->ID)->first();
        self::assertNotNull($visit);
        self::assertSame('192.0.2.15', $visit->IPAddress);
        self::assertSame('QR test visitor', $visit->UserAgent);
        self::assertNotEmpty($visit->VisitedAt);

        $table = DataObject::getSchema()->tableName(TrackedQRCode::class);
        DB::prepared_query("UPDATE \"$table\" SET \"TargetURL\" = ? WHERE \"ID\" = ?", ['javascript:alert(1)', $qrCode->ID]);
        self::assertSame(404, $controller->index($request)->getStatusCode());
        self::assertSame(1, QRCodeVisit::get()->filter('QRCodeID', $qrCode->ID)->count());
        DB::prepared_query("UPDATE \"$table\" SET \"TargetURL\" = ? WHERE \"ID\" = ?", ['https://www.google.de', $qrCode->ID]);

        $qrCode->Enabled = false;
        $qrCode->write();
        self::assertSame(404, $controller->index($request)->getStatusCode());
        $qrCode->delete();
        self::assertSame(404, $controller->index($request)->getStatusCode());
        self::assertSame(0, QRCodeVisit::get()->filter('IPAddress', '192.0.2.15')->count());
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
