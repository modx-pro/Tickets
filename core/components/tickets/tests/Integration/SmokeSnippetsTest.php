<?php

declare(strict_types=1);

namespace ModxPro\Tickets\Tests\Integration;

use TicketTotal;

/**
 * Smoke coverage: every public snippet is exercised once against a
 * small created section/ticket tree, asserting output shape and key
 * values. This guards whole-package wiring (install, pdoTools
 * service, chunks, Jevix fixture) against fatals after upgrades —
 * deep behavioural contracts belong in dedicated test classes.
 *
 * Note: TicketComments/TicketForm depend on $modx->resource, so the
 * current resource is pointed at the smoke ticket for those runs
 * and restored afterwards.
 */
class SmokeSnippetsTest extends ModxTestCase
{
    /** @var int */
    private $sectionId = 0;

    /** @var int */
    private $ticketId = 0;

    /** @var mixed */
    private $previousResource;

    /** @var array<int, object> */
    private $created = array();

    protected function setUp(): void
    {
        parent::setUp();

        $this->previousResource = self::$modx->resource;
        $template = (int)self::$modx->resource->get('template');

        // Create through the core resource processors (not raw object
        // save) so alias/uri/publishedon/context fields are populated
        // exactly like in real manager/front-end usage — list snippets
        // filter on those fields.
        $sectionResponse = self::$modx->runProcessor('resource/create', array(
            'pagetitle' => '__test_smoke_section',
            'published' => 1,
            'template' => $template,
            'parent' => 0,
            'context_key' => 'web',
            'class_key' => 'TicketsSection',
        ));
        $this->assertFalse(
            $sectionResponse->isError(),
            'Smoke TicketsSection creation failed: ' . $sectionResponse->getMessage()
        );
        $this->sectionId = (int)$sectionResponse->response['object']['id'];
        $section = self::$modx->getObject('TicketsSection', $this->sectionId);
        $this->assertNotEmpty($section, 'Smoke TicketsSection was not persisted');
        $this->created[] = $section;

        $ticketResponse = self::$modx->runProcessor('resource/create', array(
            'pagetitle' => '__test_smoke_ticket',
            'alias' => '__test-smoke-ticket',
            'published' => 1,
            'template' => $template,
            'parent' => $this->sectionId,
            'context_key' => 'web',
            'class_key' => 'Ticket',
            'introtext' => 'Smoke intro',
            'content' => 'Smoke content',
        ));
        $this->assertFalse(
            $ticketResponse->isError(),
            'Smoke Ticket creation failed: ' . $ticketResponse->getMessage()
        );
        $this->ticketId = (int)$ticketResponse->response['object']['id'];
        $ticket = self::$modx->getObject('Ticket', $this->ticketId);
        $this->assertNotEmpty($ticket, 'Smoke Ticket was not persisted');
        $this->created[] = $ticket;
        // Ensure published visibility regardless of the user context
        // the processors ran in; list snippets only return published
        // resources.
        foreach (array($section, $ticket) as $fixture) {
            $fixture->set('published', 1);
            $fixture->set('publishedon', date('Y-m-d H:i:s'));
            $fixture->save();
        }
        // Raw processor creation does not create TicketTotal rows
        // (production flows create them via Ticket::_getVirtualFields);
        // list snippets LEFT JOIN totals and read their fields.
        foreach (array(
            array($this->sectionId, 'TicketsSection'),
            array($this->ticketId, 'Ticket'),
        ) as $totalKey) {
            if (!self::$modx->getObject('TicketTotal', array('id' => $totalKey[0], 'class' => $totalKey[1]))) {
                // Production path (Ticket::_getVirtualFields): creates
                // the stub row as a new object and fills aggregates.
                $fetched = TicketTotal::createAndFetch(self::$modx, $totalKey[0], $totalKey[1]);
                fwrite(STDERR, "\nDEBUG totals: key=" . json_encode($totalKey)
                    . " fetched=" . json_encode($fetched)
                    . " count=" . self::$modx->getCount('TicketTotal', array('id' => $totalKey[0], 'class' => $totalKey[1]))
                    . " user=" . self::$modx->user->get('id') . "\n");
                $this->assertNotEmpty(
                    self::$modx->getObject('TicketTotal', array('id' => $totalKey[0], 'class' => $totalKey[1])),
                    'Smoke TicketTotal was not created for ' . $totalKey[1] . '#' . $totalKey[0]
                );
            }
        }

        self::$modx->resource = $ticket;
        self::$modx->cacheManager->clearCache();
        self::$modx->getContext('web')->prepare(true);
    }

    protected function tearDown(): void
    {
        self::$modx->resource = $this->previousResource;
        foreach (array_reverse($this->created) as $resource) {
            $resource->remove();
        }
        $this->created = array();
        self::$modx->cacheManager->clearCache();

        parent::tearDown();
    }

    public function testSmokeGetTickets(): void
    {
        // Default packaged chunk (tpl.Tickets.list.row) renders
        // [[+pagetitle]]; @INLINE binding is not relied upon here.
        $out = (string)$this->runTicketsSnippet('getTickets', array(
            'parents' => $this->sectionId,
        ));
        $this->assertStringContainsString('__test_smoke_ticket', $out, 'getTickets output: ' . $out);
        $this->assertStringNotContainsString('Could not load', $out);
    }

    public function testSmokeGetTicketsSections(): void
    {
        $out = (string)$this->runTicketsSnippet('getTicketsSections', array(
            'parents' => 0,
        ));
        $this->assertStringContainsString('__test_smoke_section', $out, 'getTicketsSections output: ' . $out);
        $this->assertStringNotContainsString('Could not load', $out);
    }

    public function testSmokeTicketLatestTickets(): void
    {
        $out = (string)$this->runTicketsSnippet('TicketLatest', array(
            'action' => 'tickets',
            'limit' => 5,
        ));
        $this->assertStringContainsString('__test_smoke_ticket', $out, 'TicketLatest output: ' . $out);
    }

    public function testSmokeTicketLatestComments(): void
    {
        // No comments yet: the feed must render empty without errors.
        $out = (string)$this->runTicketsSnippet('TicketLatest', array(
            'action' => 'comments',
            'limit' => 5,
            'tpl' => '@INLINE [[+pagetitle]];',
        ));
        $this->assertStringNotContainsString('Could not load', $out);
    }

    public function testSmokeTicketComments(): void
    {
        $out = (string)$this->runTicketsSnippet('TicketComments');
        $this->assertNotSame('', $out);
        $this->assertStringContainsString('comments', $out);
    }

    public function testSmokeTicketForm(): void
    {
        $out = (string)$this->runTicketsSnippet('TicketForm');
        $this->assertNotSame('', $out);
        // API-mode user is a guest: the snippet renders the login
        // notice instead of the form. Either branch without fatals
        // satisfies the smoke contract.
        $this->assertMatchesRegularExpression('/<form|need to login/i', $out);
    }

    public function testSmokeTicketMeta(): void
    {
        $out = (string)$this->runTicketsSnippet('TicketMeta', array(
            'id' => $this->ticketId,
        ));
        $this->assertNotSame('', $out);
        $this->assertStringNotContainsString('Could not load resource', $out);
    }

    public function testSmokeGetComments(): void
    {
        $out = (string)$this->runTicketsSnippet('getComments', array(
            'tpl' => '@INLINE [[+id]];',
        ));
        $this->assertStringNotContainsString('Could not load', $out);
    }

    public function testSmokeGetStars(): void
    {
        $out = (string)$this->runTicketsSnippet('getStars', array(
            'tpl' => '@INLINE [[+id]];',
        ));
        $this->assertStringNotContainsString('Could not load', $out);
    }

    public function testSmokeSubscribeAuthor(): void
    {
        $out = (string)$this->runTicketsSnippet('subscribeAuthor', array(
            'createdby' => (int)self::$modx->user->get('id'),
        ));
        // Rendering depends on the current user/templates; the smoke
        // contract is that the snippet runs without fatals.
        $this->assertIsString($out);
    }
}
