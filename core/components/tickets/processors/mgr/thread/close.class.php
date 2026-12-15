<?php

namespace Tickets\Processors\Mgr\Thread;

class Close extends \MODX\Revolution\Processors\Model\UpdateProcessor
{
    /** @var TicketThread $object */
    public $object;
    public $classKey = 'tickets\Model\TicketThread';
    public $objectType = 'TicketThread';
    public $languageTopics = array('tickets:default');
    public $beforeSaveEvent = 'OnBeforeTicketThreadClose';
    public $afterSaveEvent = 'OnTicketThreadClose';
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
            'closed' => 1,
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
        $this->modx->logManagerAction($this->objectType . '_close', $this->classKey,
            $this->object->get($this->primaryKeyField));
    }

}

