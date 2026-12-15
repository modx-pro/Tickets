<?php

declare(strict_types=1);

namespace ModxPro\Tickets\Tests\Integration;

use modSnippet;
use modX;
use PHPUnit\Framework\TestCase;

/**
 * Base class for integration tests against a live MODX 2 tree with
 * Tickets (and its pdoTools dependency) installed. Set
 * MODX_TEST_BASE to the MODX root; without it every test is skipped,
 * mirroring the pdoTools3 harness layout.
 */
abstract class ModxTestCase extends TestCase
{
    /** @var modX|null */
    protected static $modx;

    /** @var mixed guest user captured right after initialize */
    private static $initialUser;

    /** @var mixed site_start resource captured right after initialize */
    private static $initialResource;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $base = getenv('MODX_TEST_BASE');
        if (!is_string($base) || $base === '' || !defined('MODX_CORE_PATH')) {
            self::$modx = null;
            self::$initialUser = null;
            self::$initialResource = null;
            return;
        }

        $modx = new modX();
        $modx->initialize('web');
        // API-mode initialize does not always populate $modx->request,
        // but processors call $modx->request->getClientIp() etc.
        $modx->getRequest();
        // Tickets::runProcessor() calls $modx->error->reset().
        $modx->getService('error', 'error.modError');
        $siteStart = (int)$modx->getOption('site_start', null, 1);
        $resource = $modx->getObject('modResource', $siteStart);
        if ($resource) {
            $modx->resource = $resource;
        }
        self::$modx = $modx;
        self::$initialUser = $modx->user;
        self::$initialResource = $modx->resource;

        self::ensureJevixFixture();
    }

    /**
     * Partial reset for single-process suite runs: restores the
     * captured user/resource and clears auth session flags. The
     * canonical isolation remains the two-process split in
     * `composer test:integration` (the unidentified TicketTotal
     * pollution mechanism is not reproduced here, #274 F6).
     */
    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        if (self::$modx) {
            if (self::$initialUser) {
                self::$modx->user = self::$initialUser;
            }
            if (self::$initialResource) {
                self::$modx->resource = self::$initialResource;
            }
            $_SESSION['modx.user.contextTokens'] = array();
            unset($_SESSION['webValidated'], $_SESSION['mgrValidated'], $_SESSION['TicketsCsrfToken']);
            unset($_SESSION['TicketComments'], $_SESSION['TicketForm']);
            foreach (array_keys($_SESSION) as $sessionKey) {
                if (strpos($sessionKey, 'modx.user.') === 0) {
                    unset($_SESSION[$sessionKey]);
                }
            }
        }
    }

    /**
     * Tickets refuses to save comments without a Jevix snippet
     * (fail-closed since 1.14.2). CI installs the real Jevix extra
     * (modx-pro/modx-jevix) before Tickets; this pass-through fixture
     * is only a fallback for local runs without it — sanitization
     * assertions detect and skip when the fixture is in use.
     */
    private static function ensureJevixFixture(): void
    {
        if (self::$modx->getObject('modSnippet', array('name' => 'Jevix'))) {
            return;
        }
        $snippet = self::$modx->newObject('modSnippet');
        $snippet->fromArray(array(
            'name' => 'Jevix',
            'description' => 'Test fixture (passthrough), created by Tickets integration tests',
            'snippet' => 'return $input;',
        ));
        $snippet->save();
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (!self::$modx instanceof modX) {
            $this->markTestSkipped('Set MODX_TEST_BASE to a live MODX 2 root with Tickets installed to run integration tests.');
        }
        $this->assertNotEmpty(
            self::$modx->getObject('modSnippet', array('name' => 'TicketComments')),
            'Tickets snippets are not installed'
        );
    }

    /**
     * @param array<string, mixed> $properties
     * @return mixed
     */
    protected function runTicketsSnippet(string $name, array $properties = array())
    {
        return self::$modx->runSnippet($name, $properties);
    }
}
