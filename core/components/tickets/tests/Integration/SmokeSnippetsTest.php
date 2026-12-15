<?php

declare(strict_types=1);

namespace ModxPro\Tickets\Tests\Integration;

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
        fwrite(STDERR, "\nDEBUG section pre-fix: " . json_encode(array(
            'class_key' => $section->get('class_key'),
            'published' => $section->get('published'),
            'publishedon' => $section->get('publishedon'),
            'deleted' => $section->get('deleted'),
            'context_key' => $section->get('context_key'),
            'uri' => $section->get('uri'),
        )) . "\n");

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
        fwrite(STDERR, "\nDEBUG ticket pre-fix: " . json_encode(array(
            'class_key' => $ticket->get('class_key'),
            'published' => $ticket->get('published'),
            'publishedon' => $ticket->get('publishedon'),
            'deleted' => $ticket->get('deleted'),
            'hidemenu' => $ticket->get('hidemenu'),
            'context_key' => $ticket->get('context_key'),
            'parent' => $ticket->get('parent'),
            'uri' => $ticket->get('uri'),
        )) . "\n");
        // resource/create in API mode runs as guest and may reset
        // published=0 (no publish_document permission); list
        // snippets only return published resources, so publish the
        // fixtures explicitly.
        foreach (array($section, $ticket) as $fixture) {
            $fixture->set('published', 1);
            $fixture->set('publishedon', date('Y-m-d H:i:s'));
            $fixture->save();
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

    /**
     * TEMP diagnostic (remove after the fixture visibility issue is
     * understood): dumps the persisted fixture fields and counts
     * that list snippets should match.
     */
    public function testDebugFixtureVisibility(): void
    {
        $ticket = self::$modx->getObject('Ticket', $this->ticketId);
        $section = self::$modx->getObject('TicketsSection', $this->sectionId);
        $fields = array(
            'ticket_class_key' => $ticket->get('class_key'),
            'ticket_published' => $ticket->get('published'),
            'ticket_publishedon' => $ticket->get('publishedon'),
            'ticket_deleted' => $ticket->get('deleted'),
            'ticket_hidemenu' => $ticket->get('hidemenu'),
            'ticket_context_key' => $ticket->get('context_key'),
            'ticket_parent' => $ticket->get('parent'),
            'ticket_uri' => $ticket->get('uri'),
            'ticket_template' => $ticket->get('template'),
            'section_class_key' => $section->get('class_key'),
            'section_published' => $section->get('published'),
            'count_ticket_class' => self::$modx->getCount('Ticket', array('class_key' => 'Ticket')),
            'count_ticket_parent' => self::$modx->getCount('Ticket', array('parent' => $this->sectionId)),
            'ids_getTickets' => $this->runTicketsSnippet('getTickets', array(
                'parents' => $this->sectionId,
                'returnIds' => 1,
            )),
        );
        fwrite(STDERR, "\nDEBUG fixture: " . json_encode($fields) . "\n");
        $snippetReturnData = (string)$this->runTicketsSnippet('getTickets', array(
            'parents' => $this->sectionId,
            'return' => 'data',
        ));
        $snippetDefault = (string)$this->runTicketsSnippet('getTickets', array(
            'parents' => $this->sectionId,
        ));
        $pdoFetch = self::$modx->getService('pdoFetch');
        $snippetSql = ($pdoFetch && method_exists($pdoFetch, 'getSql')) ? $pdoFetch->getSql() : null;
        fwrite(STDERR, "\nDEBUG sqlAfterSnippet: " . $snippetSql . "\n");
        $directRows = null;
        if ($pdoFetch) {
            $pdoFetch->setConfig(array(
                'class' => 'Ticket',
                'return' => 'data',
                'parents' => $this->sectionId,
                'where' => json_encode(array('class_key' => 'Ticket')),
            ));
            $directRows = $pdoFetch->run();
        }
        $cfg = ($pdoFetch && isset($pdoFetch->config) && is_array($pdoFetch->config))
            ? array_intersect_key($pdoFetch->config, array_flip(array('return', 'tpl', 'fastMode', 'class', 'parents')))
            : null;
        fwrite(STDERR, "\nDEBUG render2: snippetReturnDataLen=" . strlen($snippetReturnData)
            . " snippetDefaultLen=" . strlen($snippetDefault)
            . " directRows=" . json_encode(is_array($directRows) ? array_map(function ($r) {
                return isset($r['pagetitle']) ? $r['pagetitle'] : '?';
            }, $directRows) : $directRows)
            . " cfgAfter=" . json_encode($cfg) . "\n");
        $this->assertSame('Ticket', $ticket->get('class_key'));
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
