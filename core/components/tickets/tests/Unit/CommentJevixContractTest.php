<?php

declare(strict_types=1);

namespace ModxPro\Tickets\Tests\Unit;

use modX;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/model/tickets/tickets.class.php';
require_once dirname(__DIR__, 2) . '/processors/web/comment/create.class.php';
require_once dirname(__DIR__, 2) . '/processors/web/comment/update.class.php';

/**
 * Test double for the Tickets service: counts Jevix sanitization
 * calls and captures what saveComment() hands to the processor.
 * Must be declared after tickets.class.php is required.
 */
class CommentTestTickets extends \Tickets\Tickets
{
    /** @var string */
    public $capturedAction;
    /** @var array */
    public $capturedData;
    /** @var array */
    public $config;
    /** @var int */
    public $jevixCalls = 0;

    public function __construct(modX &$modx, array $config = array())
    {
        $this->modx = &$modx;
        $this->config = array_merge(array(
            // Simulate a snippet-configured guest-commenting site:
            // processors take allowGuest/autoPublish from this config,
            // never from request properties (#233).
            'allowGuest' => true,
            'allowGuestEdit' => true,
            'autoPublish' => false,
            'autoPublishGuest' => false,
            'enableCaptcha' => false,
            'json_response' => false,
            'requiredFields' => '',
            'resource' => 1,
            'validate' => false,
        ), $config);
    }

    public function Jevix($text = null, $setName = 'Ticket', $replaceTags = true)
    {
        $this->jevixCalls++;

        return '<p>Clean</p>';
    }

    public function runProcessor($action = '', $data = array())
    {
        $this->capturedAction = $action;
        $this->capturedData = $data;

        return new class {
            public function isError()
            {
                return false;
            }

            public function getObject()
            {
                return array(
                    'createdby' => 0,
                    'published' => false,
                );
            }
        };
    }
}

/**
 * Regression contract for #227: public comment processors must
 * sanitize through Jevix exactly once, store the original text in
 * `raw`, ignore client-supplied `raw`, and fail closed (no save)
 * when the Jevix snippet is unavailable.
 *
 * Ported from the former standalone _build/test.comment-jevix-contract.php.
 */
class CommentJevixContractTest extends TestCase
{
    /** @var modX */
    private $modx;

    /** @var CommentTestTickets */
    private $tickets;

    /** @var string */
    private $raw = '<p>Raw</p><script>alert(1)</script>';

    /** @var array */
    private $processorProperties;

    protected function setUp(): void
    {
        parent::setUp();

        $_SESSION = array();
        $this->modx = new modX();
        $this->tickets = new CommentTestTickets($this->modx);
        $this->modx->service = $this->tickets;

        $this->processorProperties = array(
            'allowGuest' => true,
            'allowGuestEdit' => true,
            'email' => 'guest@example.test',
            'name' => 'Guest',
            'parent' => 0,
            'published' => true,
            'raw' => 'TAMPERED',
            'requiredFields' => 'name,email',
            'text' => $this->raw,
            'thread' => 'resource-1',
        );
    }

    /**
     * @param string $class TicketCommentCreateProcessor|TicketCommentUpdateProcessor
     * @return mixed processor instance
     */
    private function makeProcessor($class)
    {
        $processor = new $class();
        $processor->modx = $this->modx;
        $processor->object = new \CommentTestObject();
        $processor->properties = $this->processorProperties;

        if ($class === 'Tickets\\Processors\\Web\\Comment\\Update') {
            $processor->object->values = array(
                'id' => 1,
                'createdby' => 0,
                'createdon' => date('Y-m-d H:i:s'),
                'deleted' => false,
                'ip' => '127.0.0.1',
                'published' => true,
            );
            // Guest ownership proof: this session created comment #1.
            $_SESSION['TicketComments']['ids'][1] = 1;
        }

        return $processor;
    }

    public function testCreateProcessorSanitizesOnceAndIgnoresClientRaw(): void
    {
        $processor = $this->makeProcessor('Tickets\\Processors\\Web\\Comment\\Create');

        $this->assertTrue($processor->process());
        $this->assertSame(1, $processor->object->saveCalls);
        $this->assertSame($this->raw, $processor->object->savedValues['raw']);
        $this->assertSame('<p>Clean</p>', $processor->object->savedValues['text']);
        $this->assertSame(1, $this->tickets->jevixCalls);
    }

    public function testUpdateProcessorSanitizesOnceAndIgnoresClientRaw(): void
    {
        $processor = $this->makeProcessor('Tickets\\Processors\\Web\\Comment\\Update');

        $this->assertTrue($processor->process());
        $this->assertSame(1, $processor->object->saveCalls);
        $this->assertSame($this->raw, $processor->object->savedValues['raw']);
        $this->assertSame('<p>Clean</p>', $processor->object->savedValues['text']);
        $this->assertSame(1, $this->tickets->jevixCalls);
    }

    /**
     * @dataProvider processorProvider
     */
    public function testProcessorsFailClosedWithoutJevix(string $class): void
    {
        $this->modx->jevixInstalled = false;
        $processor = $this->makeProcessor($class);
        if ($class === 'Tickets\\Processors\\Web\\Comment\\Update') {
            $processor->object->values['raw'] = 'previous raw';
            $processor->object->values['text'] = 'previous text';
            $processor->object->savedValues = $processor->object->values;
        }
        $persistedBefore = $processor->object->savedValues;

        $this->assertSame('err_no_jevix', $processor->process());
        $this->assertSame(0, $processor->object->saveCalls);
        $this->assertSame($persistedBefore, $processor->object->savedValues);
        $this->assertSame(0, $this->tickets->jevixCalls, 'Jevix must not run after the availability check fails');
    }

    public function testSaveCommentPassesOriginalTextWithoutClientRaw(): void
    {
        $this->tickets->saveComment(array(
            'id' => 1,
            'parent' => 0,
            'raw' => 'TAMPERED',
            'text' => $this->raw,
        ));

        $this->assertSame('Tickets\\Processors\\Web\\Comment\\Update', $this->tickets->capturedAction);
        $this->assertSame($this->raw, $this->tickets->capturedData['text']);
        $this->assertArrayNotHasKey('raw', $this->tickets->capturedData);
        $this->assertSame(0, $this->tickets->jevixCalls, 'saveComment must not sanitize before the processor');
    }

    public function testAuthenticatedUserCannotBypassPermissionWithAllowGuestFlag(): void
    {
        $this->modx->user->id = 5;
        $this->modx->user->authenticated = true;
        $this->modx->permissionList = array(); // no comment_save
        $this->processorProperties['allowGuest'] = 1;
        $this->processorProperties['published'] = 1;

        $processor = $this->makeProcessor('Tickets\\Processors\\Web\\Comment\\Create');

        $this->assertFalse($processor->process());
        $this->assertSame(0, $processor->object->saveCalls);
    }

    public function testPublishedForcedOffWithoutAutoPublishEvenWithPublishPermission(): void
    {
        // The #233 repro: an authenticated member of the shipped
        // default policies (which include comment_publish=true)
        // posts directly via the web processor with published=1
        // while the site has autoPublish off. Publication must be
        // decided by server config only.
        $this->modx->user->id = 5;
        $this->modx->user->authenticated = true;
        $this->modx->permissionList = array('comment_save', 'comment_publish');
        $this->tickets = new CommentTestTickets($this->modx, array(
            'allowGuest' => true,
            'autoPublish' => false,
        ));
        $this->modx->service = $this->tickets;
        $this->processorProperties['published'] = 1;

        $processor = $this->makeProcessor('Tickets\\Processors\\Web\\Comment\\Create');

        $this->assertTrue($processor->process());
        $this->assertFalse($processor->object->savedValues['published']);
    }

    public function testEmailValidatedDespiteTamperedRequiredFields(): void
    {
        $this->processorProperties['requiredFields'] = '';
        $this->processorProperties['email'] = 'not-an-email';

        $processor = $this->makeProcessor('Tickets\\Processors\\Web\\Comment\\Create');
        $processor->process();

        $this->assertArrayHasKey('email', $processor->fieldErrors);
    }

    public function testGuestEditRejectedAfterEditWindowExpires(): void
    {
        $processor = $this->makeProcessor('Tickets\\Processors\\Web\\Comment\\Update');
        $processor->object->values['createdon'] = date('Y-m-d H:i:s', time() - 7200);

        $this->assertSame('ticket_comment_err_no_time', $processor->process());
        $this->assertSame(0, $processor->object->saveCalls);
    }

    public function testGuestEditRejectedWhenCommentHasReplies(): void
    {
        $this->modx->stubCounts = array('TicketComment' => 1);

        $processor = $this->makeProcessor('Tickets\\Processors\\Web\\Comment\\Update');

        $this->assertSame('ticket_comment_err_has_replies', $processor->process());
        $this->assertSame(0, $processor->object->saveCalls);
    }

    public function testTicketsJevixReturnsFalseWithoutSnippet(): void
    {
        $this->modx->jevixInstalled = false;
        $service = new \Tickets\Tickets($this->modx);

        $this->assertFalse($service->Jevix('some text'));
    }

    public function testBumpLatestCacheVersionIncrementsAndClearsLegacyKeys(): void
    {
        $service = new \Tickets\Tickets($this->modx);

        $this->assertSame(1, $service->bumpLatestCacheVersion());
        $this->assertSame(2, $service->bumpLatestCacheVersion());
        $this->assertSame(2, $this->modx->cacheManager->store['tickets/latest.version']);
        $this->assertContains('tickets/latest.comments', $this->modx->cacheManager->deleted);
        $this->assertContains('tickets/latest.tickets', $this->modx->cacheManager->deleted);
    }

    public function testRunProcessorRejectsGetMutation(): void
    {
        $service = new \Tickets\Tickets($this->modx);
        $previousMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        try {
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $response = $service->runProcessor('web/comment/vote', array('id' => 1));
            $this->assertInstanceOf('MODX\\Revolution\\Processors\\ProcessorResponse', $response);
            $this->assertTrue($response->isError());

            $readOnly = $service->runProcessor('Tickets\\Processors\\Web\\Comment\\Get', array('id' => 1));
            $this->assertSame(array('action' => 'Tickets\\Processors\\Web\\Comment\\Get'), $readOnly);
        } finally {
            if ($previousMethod === null) {
                unset($_SERVER['REQUEST_METHOD']);
            } else {
                $_SERVER['REQUEST_METHOD'] = $previousMethod;
            }
        }
    }

    public function testRunProcessorAllowsPostMutation(): void
    {
        $service = new \Tickets\Tickets($this->modx);
        $previousMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        try {
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $result = $service->runProcessor('web/comment/vote', array('id' => 1));
            $this->assertSame(array('action' => 'web/comment/vote'), $result);
        } finally {
            if ($previousMethod === null) {
                unset($_SERVER['REQUEST_METHOD']);
            } else {
                $_SERVER['REQUEST_METHOD'] = $previousMethod;
            }
        }
    }

    public function testGuestEditRequiresSessionOwnership(): void
    {
        $processor = $this->makeProcessor('Tickets\\Processors\\Web\\Comment\\Update');
        unset($_SESSION['TicketComments']);

        $this->assertSame('ticket_comment_err_wrong_user', $processor->process());
        $this->assertSame(0, $processor->object->saveCalls);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function processorProvider(): array
    {
        return array(
            'create' => array('Tickets\\Processors\\Web\\Comment\\Create'),
            'update' => array('Tickets\\Processors\\Web\\Comment\\Update'),
        );
    }
}
