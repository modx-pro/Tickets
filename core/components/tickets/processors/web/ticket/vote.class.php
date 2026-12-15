<?php

namespace Tickets\Processors\Web\Ticket;

use PDO;

class Vote extends \MODX\Revolution\Processors\Model\CreateProcessor
{
    /** @var \tickets\Model\TicketVote $object */
    public $object;
    public $objectType = 'TicketVote';
    public $classKey = 'tickets\Model\TicketVote';
    public $languageTopics = array('tickets:default');
    public $beforeSaveEvent = 'OnBeforeTicketVote';
    public $afterSaveEvent = 'OnTicketVote';
    public $permission = 'ticket_vote';
    /** @var \tickets\Model\Ticket|\MODX\Revolution\modResource $ticket */
    private $ticket;


    /**
     * @return bool|null|string
     */
    public function beforeSet()
    {
        $id = (int)$this->getProperty('id');

        if (!$this->modx->user->isAuthenticated($this->modx->context->key)) {
            return $this->modx->lexicon('permission_denied');
        } elseif (!$this->ticket = $this->modx->getObject('MODX\Revolution\modResource', $id)) {
            return $this->modx->lexicon('ticket_err_ticket');
        } elseif ($this->ticket->createdby == $this->modx->user->id) {
            return $this->modx->lexicon('ticket_err_vote_own');
        } /** @var \tickets\Model\TicketVote $vote */
        elseif ($this->modx->getCount($this->classKey,
            array('id' => $id, 'createdby' => $this->modx->user->id, 'class' => 'tickets\Model\Ticket'))
        ) {
            return $this->modx->lexicon('ticket_err_vote_already');
        }

        return true;
    }


    /**
     * @return bool
     */
    public function beforeSave()
    {
        /** @var \tickets\Model\TicketsSection $section */
        if ($section = $this->ticket->getOne('Section')) {
            $ratings = $section->getProperties('ratings');
            if (isset($ratings['days_ticket_vote']) && $ratings['days_ticket_vote'] !== '') {
                $max = strtotime($this->ticket->get('createdon')) + ((float)$ratings['days_ticket_vote'] * 86400);
                if (time() > $max) {
                    return $this->modx->lexicon('ticket_err_vote_ticket_days');
                }
            }
        }

        $this->modx->getRequest();
        $ip = $this->modx->request->getClientIp();

        $value = $this->getProperty('value');
        if ($value > 0) {
            $value = 1;
        } elseif ($value < 0) {
            $value = -1;
        } else {
            $value = 0;
        }

        $this->object->set('id', $this->ticket->id);
        $this->object->set('owner', $this->ticket->createdby);
        $this->object->set('class', 'tickets\Model\Ticket');
        $this->object->set('value', $value);
        $this->object->set('ip', $ip['ip']);
        $this->object->set('createdon', date('Y-m-d H:i:s'));
        $this->object->set('createdby', $this->modx->user->id);

        return true;
    }


    /**
     * @return array|string
     */
    public function cleanup()
    {
        if ($this->ticket instanceof \tickets\Model\Ticket) {
            $rating = $this->ticket->getRating();
        } else {
            $rating = array('rating' => 0, 'rating_plus' => 0, 'rating_minus' => 0);

            $q = $this->modx->newQuery('tickets\Model\TicketVote', array('id' => $this->ticket->id, 'class' => 'tickets\Model\Ticket'));
            $q->innerJoin('MODX\Revolution\modUser', 'User', '`User`.`id` = `TicketVote`.`createdby`');
            $q->select('value');
            $tstart = microtime(true);
            if ($q->prepare() && $q->stmt->execute()) {
                $this->modx->startTime += microtime(true) - $tstart;
                $this->modx->executedQueries++;
                $rows = $q->stmt->fetchAll(PDO::FETCH_COLUMN);
                foreach ($rows as $value) {
                    $rating['rating'] += $value;
                    if ($value > 0) {
                        $rating['rating_plus'] += $value;
                    } elseif ($value < 0) {
                        $rating['rating_minus'] += $value;
                    }
                }
                $this->ticket->setProperties($rating, 'tickets', true);
                $this->ticket->save();
            }
        }

        return $this->success('', $rating);
    }

}
