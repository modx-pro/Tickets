<?php

namespace Tickets\Processors\Mgr\Thread;

class Delete extends \MODX\Revolution\Processors\Model\UpdateProcessor
{
    /** @var TicketThread $object */
    public $object;
    public $classKey = 'tickets\Model\TicketThread';
    public $objectType = 'TicketThread';
    public $languageTopics = array('tickets:default');
    public $beforeSaveEvent = 'OnBeforeTicketThreadDelete';
    public $afterSaveEvent = 'OnTicketThreadDelete';
    public $permission = 'thread_delete';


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
            'deleted' => 1,
            'deletedon' => time(),
            'deletedby' => $this->modx->user->get('id'),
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
        $this->modx->logManagerAction($this->objectType . '_delete', $this->classKey,
            $this->object->get($this->primaryKeyField));
    }

}

