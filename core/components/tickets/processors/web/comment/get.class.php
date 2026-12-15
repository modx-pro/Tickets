<?php

namespace Tickets\Processors\Web\Comment;

class Get extends \MODX\Revolution\Processors\Model\GetProcessor
{
    public $objectType = 'TicketComment';
    public $classKey = 'tickets\Model\TicketComment';
    public $languageTopics = array('tickets:default');


    /**
     * @return bool|string
     */
    public function initialize()
    {
        $result = parent::initialize();
        if ($result !== true) {
            return $result;
        }

        // Only the author (or a manager-session moderator) may fetch
        // a comment through the processor directly; Tickets::getComment()
        // applies the same rules on top. Deleted comments are
        // moderator-only. Note: comment_publish is NOT a moderator
        // marker here — it ships in the default member policies.
        $moderator = (bool)$this->modx->user->get('sudo')
            || $this->modx->user->isMember('Administrator')
            || $this->modx->user->hasSessionContext('mgr');
        if ($this->object->get('deleted') && !$moderator) {
            return $this->modx->lexicon('access_denied');
        }
        if (!$moderator) {
            if ($this->modx->user->isAuthenticated($this->modx->context->key)) {
                if ($this->object->get('createdby') != $this->modx->user->id) {
                    return $this->modx->lexicon('access_denied');
                }
            } elseif (!isset($_SESSION['TicketComments']['ids'][$this->object->get('id')])) {
                return $this->modx->lexicon('access_denied');
            }
        }

        return true;
    }


    /**
     * @return array|string
     */
    public function cleanup()
    {
        $comment = $this->object->toArray();
        $comment['text'] = html_entity_decode($comment['text']);
        $comment['raw'] = html_entity_decode($comment['raw']);
        // The edit flow needs raw/email of the verified owner (see
        // Tickets::getComment()); the IP is never needed on the web.
        unset($comment['ip']);

        return $this->success('', $comment);
    }

}


