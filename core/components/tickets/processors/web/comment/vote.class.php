<?php

namespace Tickets\Processors\Web\Comment;

class Vote extends \MODX\Revolution\Processors\Model\CreateProcessor
{
    /** @var \tickets\Model\TicketVote $object */
    public $object;
    public $objectType = 'TicketVote';
    public $classKey = 'tickets\Model\TicketVote';
    public $languageTopics = array('tickets:default');
    public $beforeSaveEvent = 'OnBeforeCommentVote';
    public $afterSaveEvent = 'OnCommentVote';
    public $permission = 'comment_vote';
    /** @var \tickets\Model\TicketComment $comment */
    private $comment;


    /**
     * @return bool|null|string
     */
    public function beforeSet()
    {
        $id = (int)$this->getProperty('id');

        if (!$this->modx->user->isAuthenticated($this->modx->context->key)) {
            return $this->modx->lexicon('permission_denied');
        } elseif (!$this->comment = $this->modx->getObject('tickets\Model\TicketComment', compact('id'))) {
            return $this->modx->lexicon('ticket_comment_err_comment');
        } elseif ($this->comment->createdby == $this->modx->user->id) {
            return $this->modx->lexicon('ticket_comment_err_vote_own');
        } elseif ($this->modx->getCount($this->classKey,
            array('id' => $id, 'createdby' => $this->modx->user->get('id'), 'class' => 'tickets\Model\TicketComment'))
        ) {
            return $this->modx->lexicon('ticket_comment_err_vote_already');
        }

        return true;
    }


    /**
     * @return bool
     */
    public function beforeSave()
    {
        /** @var \tickets\Model\TicketThread $thread */
        if ($thread = $this->comment->getOne('Thread')) {
            /** @var \tickets\Model\Ticket $ticket */
            if ($ticket = $thread->getOne('Ticket')) {
                /** @var \tickets\Model\TicketsSection $section */
                if ($section = $ticket->getOne('Section')) {
                    $ratings = $section->getProperties('ratings');
                    if (isset($ratings['days_comment_vote']) && $ratings['days_comment_vote'] !== '') {
                        $max = strtotime($this->comment->get('createdon')) + ((float)$ratings['days_comment_vote'] * 86400);
                        if (time() > $max) {
                            return $this->modx->lexicon('ticket_err_vote_comment_days');
                        }
                    }
                }
            }
        }

        $this->modx->getRequest();
        $ip = $this->modx->request->getClientIp();

        $value = $this->getProperty('value');
        $value = $value > 0
            ? 1
            : -1;

        $this->object->set('id', $this->comment->get('id'));
        $this->object->set('owner', $this->comment->get('createdby'));
        $this->object->set('class', 'tickets\Model\TicketComment');
        $this->object->set('value', $value);
        $this->object->set('ip', $ip['ip']);
        $this->object->set('createdon', date('Y-m-d H:i:s'));
        $this->object->set('createdby', $this->modx->user->get('id'));

        return true;
    }


    /**
     * @return array|string
     */
    public function cleanup()
    {
        $rating = $this->comment->updateRating();

        return $this->success('', $rating);
    }

}
