<?php

declare(strict_types=1);

namespace ModxPro\Tickets\Tests\Integration;

use Tickets;

/**
 * Regression flows for the 1.14.3 hardening wave, exercised through
 * the real processors/service against the installed MODX tree:
 * comment publication rules, guest edit ownership, voting/starring,
 * upload denials, mgr publishing, and SQL-fragment regressions.
 *
 * Permission-matrix specifics that need fabricated policies are
 * covered by the unit suite instead; here the installer's admin
 * (sudo) and the guest user drive the flows end to end.
 */
class RegressionFlowsTest extends ModxTestCase
{
    /** @var mixed */
    private static $guestUser;

    /** @var mixed */
    private static $originalResource;

    /** @var int */
    private static $fixtureSeq = 0;

    /** @var int */
    private $sectionId = 0;

    /** @var int */
    private $ticketId = 0;

    /** @var int */
    private $threadId = 0;

    /** @var array<int, object> */
    private $created = array();

    /** @var array<int, int> comment ids created by a test */
    private $commentIds = array();

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        if (self::$modx) {
            self::$guestUser = self::$modx->user;
            self::$originalResource = self::$modx->resource;
            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->logoutGuest();

        $template = (int)self::$modx->resource->get('template');
        $suffix = ++self::$fixtureSeq;
        // Direct object creation: resource/create processors depend
        // on the acting user's permissions/session state, which this
        // suite deliberately varies between tests.
        $section = self::$modx->newObject('TicketsSection');
        $section->fromArray(array(
            'pagetitle' => '__test_regression_section_' . $suffix,
            'published' => 1,
            'publishedon' => date('Y-m-d H:i:s'),
            'template' => $template,
            'parent' => 0,
            'context_key' => 'web',
            'deleted' => 0,
            'hidemenu' => 0,
        ));
        $this->assertNotFalse($section->save(), 'Smoke TicketsSection was not saved');
        $this->sectionId = (int)$section->get('id');
        $this->created[] = $section;

        $ticket = self::$modx->newObject('Ticket');
        $ticket->fromArray(array(
            'pagetitle' => '__test_regression_ticket_' . $suffix,
            'alias' => '__test-regression-ticket-' . $suffix,
            'published' => 1,
            'publishedon' => date('Y-m-d H:i:s'),
            'template' => $template,
            'parent' => $this->sectionId,
            'context_key' => 'web',
            'deleted' => 0,
            'hidemenu' => 0,
            'introtext' => 'Regression intro',
            'content' => 'Regression content',
        ));
        $this->assertNotFalse($ticket->save(), 'Smoke Ticket was not saved');
        $this->ticketId = (int)$ticket->get('id');
        $this->created[] = $ticket;
        foreach (array(
            array($this->sectionId, 'TicketsSection'),
            array($this->ticketId, 'Ticket'),
        ) as $totalKey) {
            if (!self::$modx->getObject('TicketTotal', array('id' => $totalKey[0], 'class' => $totalKey[1]))) {
                \TicketTotal::createAndFetch(self::$modx, $totalKey[0], $totalKey[1]);
            }
        }
        self::$modx->resource = $ticket;

        // The comment thread the snippet would create on render.
        $thread = self::$modx->newObject('TicketThread');
        $thread->fromArray(array(
            'name' => 'resource-' . $this->ticketId,
            'resource' => $this->ticketId,
            'createdby' => 0,
            'createdon' => date('Y-m-d H:i:s'),
            'properties' => array(),
        ));
        $this->assertNotFalse($thread->save(), 'Smoke TicketThread was not saved');
        $this->threadId = (int)$thread->get('id');
        $this->created[] = $thread;
    }

    protected function tearDown(): void
    {
        $this->logoutGuest();
        foreach (array_reverse($this->commentIds) as $commentId) {
            if ($comment = self::$modx->getObject('TicketComment', $commentId)) {
                $comment->remove();
            }
        }
        $this->commentIds = array();
        self::$modx->resource = self::$originalResource;
        foreach (array_reverse($this->created) as $resource) {
            $resource->remove();
        }
        $this->created = array();
        self::$modx->cacheManager->clearCache();

        parent::tearDown();
    }

    /**
     * Switch the API-mode modx user to the installer admin (sudo).
     */
    private function loginAsAdmin(): void
    {
        $admin = self::$modx->getObject('modUser', 1);
        $this->assertNotEmpty($admin, 'Installer admin user #1 not found');
        self::$modx->user = $admin;
        $_SESSION['modx.user.contextTokens'] = array('web' => 1, 'mgr' => 1);
        $_SESSION['webValidated'] = 1;
        $_SESSION['mgrValidated'] = 1;
        unset($_SESSION['modx.user.1.attributes']);
    }

    private function logoutGuest(): void
    {
        if (self::$guestUser) {
            self::$modx->user = self::$guestUser;
        }
        $_SESSION['modx.user.contextTokens'] = array();
        unset($_SESSION['webValidated'], $_SESSION['mgrValidated']);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function makeTicketsService(array $config = array()): Tickets
    {
        $merged = array_merge(array(
            'resource' => $this->ticketId,
            'allowGuest' => true,
            'allowGuestEdit' => true,
            'autoPublish' => true,
            'autoPublishGuest' => true,
            'requiredFields' => 'name,email',
            'allowFiles' => true,
            'json_response' => false,
        ), $config);
        // Processors resolve allowGuest/autoPublish from the shared
        // Tickets singleton (as in the action.php flow), so prime it
        // with this scenario's config instead of a fresh instance.
        unset(self::$modx->services['tickets']);

        return self::$modx->getService('tickets', 'Tickets', self::$modx->getOption('tickets.core_path', null,
            self::$modx->getOption('core_path') . 'components/tickets/') . 'model/tickets/', $merged);
    }

    /**
     * @return int created comment id
     */
    private function createGuestComment(Tickets $service, string $text): int
    {
        $result = $service->saveComment(array(
            'thread' => 'resource-' . $this->ticketId,
            'parent' => 0,
            'text' => $text,
            'name' => 'Regression Guest',
            'email' => 'guest@example.test',
        ));
        $this->assertTrue($result['success'], 'Guest comment save failed: ' . json_encode($result));
        // The processor stores the original text in `raw` (unique per
        // test); the payload id must point at that very row (#274 F4).
        $comment = self::$modx->getObject('TicketComment', array('raw' => $text, 'thread' => $this->threadId));
        $this->assertNotEmpty($comment, 'Created comment not found by raw text');
        $commentId = (int)$comment->get('id');
        $this->assertSame($commentId, (int)($result['data']['id'] ?? 0), 'saveComment payload id mismatch');
        $this->commentIds[] = $commentId;

        return $commentId;
    }

    public function testGuestCommentPublishedWhenAutoPublishGuestOn(): void
    {
        $commentId = $this->createGuestComment($this->makeTicketsService(), 'GuestFlowPublished');
        $comment = self::$modx->getObject('TicketComment', $commentId);
        $this->assertNotEmpty($comment);
        $this->assertEquals(1, $comment->get('published'));
        $this->assertEquals(0, $comment->get('createdby'));
    }

    public function testGuestCommentUnpublishedWhenAutoPublishGuestOff(): void
    {
        $service = $this->makeTicketsService(array('autoPublishGuest' => false));
        $commentId = $this->createGuestComment($service, 'GuestFlowModerated');
        $comment = self::$modx->getObject('TicketComment', $commentId);
        $this->assertNotEmpty($comment);
        $this->assertEmpty($comment->get('published'));
    }

    public function testDirectProcessorCannotForcePublication(): void
    {
        $service = $this->makeTicketsService(array('autoPublishGuest' => false));
        $result = $service->saveComment(array(
            'thread' => 'resource-' . $this->ticketId,
            'parent' => 0,
            'text' => 'DirectTamperAttempt',
            'name' => 'Regression Guest',
            'email' => 'guest@example.test',
            'published' => 1,
        ));
        $this->assertTrue($result['success'], json_encode($result));
        $comment = self::$modx->getObject('TicketComment', array(
            'raw' => 'DirectTamperAttempt',
            'thread' => $this->threadId,
        ));
        $this->assertNotEmpty($comment);
        $this->commentIds[] = (int)$comment->get('id');
        $this->assertEmpty($comment->get('published'), 'published=1 from the request must not bypass moderation');
    }

    public function testGuestCanEditOwnCommentWithinWindow(): void
    {
        $service = $this->makeTicketsService();
        $commentId = $this->createGuestComment($service, 'GuestEditOriginal');

        $result = $service->saveComment(array(
            'id' => $commentId,
            'thread' => 'resource-' . $this->ticketId,
            'parent' => 0,
            'text' => 'GuestEditUpdated',
            'name' => 'Regression Guest',
            'email' => 'guest@example.test',
        ));
        $this->assertTrue($result['success'], json_encode($result));
        $comment = self::$modx->getObject('TicketComment', $commentId);
        $this->assertStringContainsString('GuestEditUpdated', (string)$comment->get('raw'));
    }

    public function testCommentTextIsSanitizedAndRawPreserved(): void
    {
        $commentId = $this->createGuestComment(
            $this->makeTicketsService(),
            '<p>Hello</p><script>alert(1)</script>'
        );
        $comment = self::$modx->getObject('TicketComment', $commentId);
        $this->assertStringContainsString('<script>', (string)$comment->get('raw'), 'raw keeps the original text');

        $jevix = self::$modx->getObject('modSnippet', array('name' => 'Jevix'));
        $isFixture = !$jevix || strpos((string)$jevix->get('content'), 'return $input') !== false;
        if (!$isFixture) {
            $this->assertStringNotContainsString('<script>', (string)$comment->get('text'), 'stored text must be Jevix-sanitized');
        } else {
            $this->markTestSkipped('Passthrough Jevix fixture in this environment; sanitization covered by unit tests.');
        }
    }

    public function testVoteAndStarOnGuestComment(): void
    {
        $commentId = $this->createGuestComment($this->makeTicketsService(), 'VoteTargetComment');
        $this->loginAsAdmin();
        $service = $this->makeTicketsService();

        $vote = $service->voteComment($commentId, 1);
        $this->assertTrue($vote['success'], json_encode($vote));

        $star = $service->starComment($commentId);
        $this->assertTrue($star['success'], json_encode($star));
        $this->assertNotEmpty(
            self::$modx->getObject('TicketStar', array('id' => $commentId, 'class' => 'TicketComment', 'createdby' => 1)),
            'Star row was not created'
        );
    }

    public function testFileUploadRejectsLocalFileProperty(): void
    {
        $this->loginAsAdmin();
        $filesBefore = self::$modx->getCount('TicketFile', array('class' => 'Ticket'));
        $response = self::$modx->runProcessor('web/file/upload', array(
            'file' => '/etc/passwd',
            'tid' => $this->ticketId,
            'class' => 'Ticket',
        ), array('processors_path' => MODX_CORE_PATH . 'components/tickets/processors/'));
        $this->assertTrue($response->isError(), 'file= local path must not be accepted as an upload');
        $this->assertSame($filesBefore, self::$modx->getCount('TicketFile', array('class' => 'Ticket')));
    }

    public function testFileUploadRejectsArbitraryClass(): void
    {
        $this->loginAsAdmin();
        $response = self::$modx->runProcessor('web/file/upload', array(
            'tid' => $this->ticketId,
            'class' => 'modUser',
        ), array('processors_path' => MODX_CORE_PATH . 'components/tickets/processors/'));
        $this->assertTrue($response->isError(), 'Arbitrary processor class must be rejected');
    }

    public function testMgrPublishProcessorPublishesComment(): void
    {
        $commentId = $this->createGuestComment(
            $this->makeTicketsService(array('autoPublishGuest' => false)),
            'MgrPublishTarget'
        );
        $comment = self::$modx->getObject('TicketComment', $commentId);
        $this->assertEmpty($comment->get('published'));

        $this->loginAsAdmin();
        $response = self::$modx->runProcessor('mgr/comment/publish', array('id' => $commentId), array(
            'processors_path' => MODX_CORE_PATH . 'components/tickets/processors/',
        ));
        $this->assertFalse($response->isError(), 'mgr publish failed: ' . $response->getMessage());
        $comment = self::$modx->getObject('TicketComment', $commentId);
        $this->assertEquals(1, $comment->get('published'));
    }

    public function testGetCommentsUserFilterDoesNotLeakOnSqlPayload(): void
    {
        $this->createGuestComment($this->makeTicketsService(), 'SqlPayloadCanaryText');
        $out = (string)$this->runTicketsSnippet('getComments', array(
            'user' => "x') OR ('1'='1",
            'tpl' => '@INLINE [[+text]];',
        ));
        $this->assertStringNotContainsString('SqlPayloadCanaryText', $out);
    }

    public function testGetNewCommentsFiltersAndAdvancesWatermark(): void
    {
        $past = date('Y-m-d H:i:s', time() - 3600);
        $recent = date('Y-m-d H:i:s', time() - 60);
        $makeComment = function (string $text, int $published, int $deleted) use ($recent) {
            $comment = self::$modx->newObject('TicketComment');
            $comment->fromArray(array(
                'thread' => $this->threadId,
                'parent' => 0,
                'text' => $text,
                'raw' => $text,
                'name' => 'Regression Guest',
                'email' => 'guest@example.test',
                'ip' => '127.0.0.1',
                'createdby' => 0,
                'createdon' => $recent,
                'published' => $published,
                'deleted' => $deleted,
            ));
            $this->assertNotFalse($comment->save(), 'Fixture comment was not saved');
            $this->commentIds[] = (int)$comment->get('id');

            return $comment;
        };
        $makeComment('NewCommentsVisible', 1, 0);
        // Distinct raw marker on the visible comment: getNewComments
        // must not select/expose raw (#255).
        $visible = self::$modx->getObject('TicketComment', array('raw' => 'NewCommentsVisible'));
        $visible->set('raw', 'NewCommentsRawSecret');
        $visible->save();
        $makeComment('NewCommentsDeleted', 1, 1);
        $makeComment('NewCommentsUnpublished', 0, 0);

        $view = self::$modx->newObject('TicketView');
        $view->fromArray(array(
            'parent' => $this->ticketId,
            'uid' => 1,
            'guest_key' => '',
            'timestamp' => $past,
        ), '', true, true);
        $this->assertNotFalse($view->save(), 'Fixture TicketView was not saved');

        $this->loginAsAdmin();
        $service = $this->makeTicketsService();
        $result = $service->getNewComments('resource-' . $this->ticketId);
        $this->assertTrue($result['success'], json_encode($result));
        $this->assertFalse($result['data']['has_more']);
        $this->assertCount(1, $result['data']['comments'], 'Only the published non-deleted comment must be returned');
        $only = reset($result['data']['comments']);
        $this->assertIsString($only);
        $this->assertStringContainsString('NewCommentsVisible', $only);
        $this->assertStringNotContainsString('NewCommentsRawSecret', $only);

        $second = $service->getNewComments('resource-' . $this->ticketId);
        $this->assertTrue($second['success'], json_encode($second));
        $this->assertCount(0, $second['data']['comments'], 'Watermark must advance past returned comments');

        self::$modx->removeCollection('TicketView', array('parent' => $this->ticketId, 'uid' => 1));
    }

    public function testTicketCommentsMaxCommentsLoadsMissingAncestors(): void
    {
        $makeComment = function (string $text, int $parent) {
            $comment = self::$modx->newObject('TicketComment');
            $comment->fromArray(array(
                'thread' => $this->threadId,
                'parent' => $parent,
                'text' => $text,
                'raw' => $text,
                'name' => 'Regression Guest',
                'email' => 'guest@example.test',
                'ip' => '127.0.0.1',
                'createdby' => 0,
                'createdon' => date('Y-m-d H:i:s', time() - 3600 + (int)$parent),
                'published' => 1,
                'deleted' => 0,
            ));
            $this->assertNotFalse($comment->save(), 'Fixture comment was not saved');
            $this->commentIds[] = (int)$comment->get('id');

            return (int)$comment->get('id');
        };
        $alpha = $makeComment('MaxWinAlpha', 0);
        $makeComment('MaxWinBeta', $alpha);
        $gamma = $makeComment('MaxWinGamma', 0);
        $makeComment('MaxWinDelta', $gamma);
        $makeComment('MaxWinEpsilon', 0);

        // Preconditions: fixtures are published rows bound to the
        // thread the snippet resolves by name.
        $this->assertSame(
            5,
            (int)self::$modx->getCount('TicketComment', array(
                'thread' => $this->threadId,
                'published' => 1,
                'deleted' => 0,
            )),
            'Fixture comments not found as published rows in the thread'
        );
        $threadByName = self::$modx->getObject('TicketThread', array('name' => 'resource-' . $this->ticketId));
        $this->assertNotEmpty($threadByName, 'Thread not found by resource name');
        $this->assertSame($this->threadId, (int)$threadByName->get('id'), 'Thread name resolves to a different thread row');

        // pdoFetch/Tickets are process-wide singletons in API mode:
        // earlier tests prime them with processor-oriented configs
        // that leak into snippet runs in this process (production
        // requests are fresh processes). Drop both so each
        // TicketComments run starts from a clean config.
        $runTicketComments = function (array $props) {
            unset(self::$modx->services['pdoFetch']);
            unset(self::$modx->services['tickets']);

            return (string)$this->runTicketsSnippet('TicketComments', $props);
        };
        // fastMode=0 keeps chunk rendering on the parser path that
        // the service-level templateNode tests exercise in API mode.
        $inline = array(
            'fastMode' => 0,
        );

        // Flat mode ignores maxComments (pagination stays with limit/offset).
        $flat = $runTicketComments(array_merge($inline, array(
            'maxComments' => 2,
            'tree' => 0,
            'allowGuest' => 1,
        )));
        $this->assertStringContainsString('MaxWinAlpha', $flat, 'Flat mode must not apply the tree window: ' . $flat);

        // Window = newest two (Delta, Epsilon); Delta's parent Gamma
        // is outside the window and must be loaded as an ancestor.
        $windowed = $runTicketComments(array_merge($inline, array(
            'maxComments' => 2,
            'tree' => 1,
            'allowGuest' => 1,
        )));
        $this->assertStringContainsString('MaxWinDelta', $windowed, $windowed);
        $this->assertStringContainsString('MaxWinEpsilon', $windowed, $windowed);
        $this->assertStringContainsString('MaxWinGamma', $windowed, 'Missing ancestor must be loaded beyond the window: ' . $windowed);
        $this->assertStringNotContainsString('MaxWinAlpha', $windowed);
        $this->assertStringNotContainsString('MaxWinBeta', $windowed);
        $this->assertLessThan(
            strpos($windowed, 'MaxWinDelta'),
            strpos($windowed, 'MaxWinGamma'),
            'Ancestor must render before its child'
        );
    }

    public function testQueueSendHonorsPreloadedBlockedProfile(): void
    {
        $this->loginAsAdmin();
        $admin = self::$modx->getObject('modUser', 1);
        $this->assertNotEmpty($admin, 'Installer admin user #1 not found');
        $profile = $admin->getOne('Profile');
        $this->assertNotEmpty($profile, 'Admin profile not found');
        $originalBlocked = $profile->get('blocked');

        $queue = self::$modx->newObject('TicketQueue');
        $queue->fromArray(array(
            'uid' => 1,
            'subject' => 'Preloaded blocked probe',
            'body' => 'probe',
            'email' => '',
        ));
        try {
            $profile->set('blocked', 1);
            $profile->save();
            $this->assertFalse(
                $queue->Send($admin, $profile, true),
                'Preloaded blocked profile must skip the letter'
            );
        } finally {
            $profile->set('blocked', $originalBlocked);
            $profile->save();
        }

        $guestQueue = self::$modx->newObject('TicketQueue');
        $guestQueue->fromArray(array(
            'uid' => 0,
            'subject' => 'Guest no-email probe',
            'body' => 'probe',
            'email' => '',
        ));
        $this->assertFalse(
            $guestQueue->Send(null, null, true),
            'Guest letter without an email must not send'
        );
    }
}
