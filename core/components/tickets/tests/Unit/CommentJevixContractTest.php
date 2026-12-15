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
class CommentTestTickets extends \Tickets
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
            'allowGuest' => false,
            'allowGuestEdit' => false,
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

        if ($class === 'TicketCommentUpdateProcessor') {
            $processor->object->values = array(
                'createdby' => 0,
                'createdon' => date('Y-m-d H:i:s'),
                'deleted' => false,
                'ip' => '127.0.0.1',
                'published' => true,
            );
        }

        return $processor;
    }

    public function testCreateProcessorSanitizesOnceAndIgnoresClientRaw(): void
    {
        $processor = $this->makeProcessor('TicketCommentCreateProcessor');

        $this->assertTrue($processor->process());
        $this->assertSame(1, $processor->object->saveCalls);
        $this->assertSame($this->raw, $processor->object->savedValues['raw']);
        $this->assertSame('<p>Clean</p>', $processor->object->savedValues['text']);
        $this->assertSame(1, $this->tickets->jevixCalls);
    }

    public function testUpdateProcessorSanitizesOnceAndIgnoresClientRaw(): void
    {
        $processor = $this->makeProcessor('TicketCommentUpdateProcessor');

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
        if ($class === 'TicketCommentUpdateProcessor') {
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

        $this->assertSame('web/comment/update', $this->tickets->capturedAction);
        $this->assertSame($this->raw, $this->tickets->capturedData['text']);
        $this->assertArrayNotHasKey('raw', $this->tickets->capturedData);
        $this->assertSame(0, $this->tickets->jevixCalls, 'saveComment must not sanitize before the processor');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function processorProvider(): array
    {
        return array(
            'create' => array('TicketCommentCreateProcessor'),
            'update' => array('TicketCommentUpdateProcessor'),
        );
    }
}
