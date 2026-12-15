<?php

namespace Tickets\Processors\Mgr\Thread;

class Open extends \MODX\Revolution\Processors\Model\UpdateProcessor
{
    /** @var TicketThread $object */
    public $object;
    public $classKey = 'tickets\Model\TicketThread';
    public $objectType = 'TicketThread';
    public $languageTopics = array('tickets:default');
    public $beforeSaveEvent = 'OnBeforeTicketThreadOpen';
    public $afterSaveEvent = 'OnTicketThreadOpen';
    public $permission = 'thread_close';


    /**
     * @return bool
     */
    public function beforeSet()
    {
        $this->properties = array();

        return true;
    }


    /**
     * @return bool
     */
    public function beforeSave()
    {
        $this->object->fromArray(array(
            'closed' => 0,
        ));

        return parent::beforeSave();
    }


    /**
     *
     */
    public function afterSave()
    {
        if ($Tickets = $this->modx->getService('tickets')) {
            $Tickets->bumpLatestCacheVersion();
        }

        return true;
    }


    /**
     * @param string $action
     */
    public function logManagerAction($action = '')
    {
        $this->modx->logManagerAction($this->objectType . '_open', $this->classKey,
            $this->object->get($this->primaryKeyField));
    }

}

