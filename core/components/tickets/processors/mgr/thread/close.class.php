<?php

class TicketThreadCloseProcessor extends modObjectUpdateProcessor
{
    /** @var TicketThread $object */
    public $object;
    public $classKey = 'TicketThread';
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
        if ($Tickets = $this->modx->getService('tickets', 'Tickets', $this->modx->getOption('tickets.core_path', null,
            $this->modx->getOption('core_path') . 'components/tickets/') . 'model/tickets/')) {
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

return 'TicketThreadCloseProcessor';