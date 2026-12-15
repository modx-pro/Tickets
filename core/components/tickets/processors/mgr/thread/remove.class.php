<?php

namespace Tickets\Processors\Mgr\Thread;

class Remove extends \MODX\Revolution\Processors\Model\RemoveProcessor
{
    /** @var TicketThread $object */
    public $object;
    public $checkRemovePermission = true;
    public $classKey = 'tickets\Model\TicketThread';
    public $objectType = 'TicketThread';
    public $languageTopics = array('tickets');
    public $beforeRemoveEvent = 'OnBeforeTicketThreadRemove';
    public $afterRemoveEvent = 'OnTicketThreadRemove';
    public $permission = 'thread_remove';


    /**
     * @return bool
     */
    public function beforeRemove()
    {
        $comments = $this->modx->getIterator('tickets\Model\TicketComment', array('thread' => $this->object->get('id')));
        /** @var TicketComment $comment */
        foreach ($comments as $comment) {
            $comment->remove();
        }

        return true;
    }


    /**
     * @param string $action
     */
    public function logManagerAction($action = '')
    {
        $this->modx->logManagerAction($this->objectType . '_remove', $this->classKey,
            $this->object->get($this->primaryKeyField));
    }


    /**
     *
     */
    public function afterRemove()
    {
        if ($Tickets = $this->modx->getService('tickets')) {
            $Tickets->bumpLatestCacheVersion();
        }

        return true;
    }

}

