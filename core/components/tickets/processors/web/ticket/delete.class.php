<?php

namespace Tickets\Processors\Web\Ticket;

class Delete extends \MODX\Revolution\Processors\Resource\Delete
{
    public $classKey = 'tickets\Model\Ticket';
    /** @var \MODX\Revolution\modResource $resource */
    public $resource;
    public $permission = 'ticket_delete';

    /**
     * Frontend tickets are deleted by their author only (legacy
     * MODX 2 semantics). The MODX 3 core Delete processor also
     * requires the generic delete_document permission and a
     * resource ACL policy (save+delete), which regular ticket
     * authors do not hold; both checks move here so the author
     * rule stays the single gate, while process() (events, locks,
     * cache) stays in the core class.
     *
     * @return bool
     */
    public function checkPermissions()
    {
        $id = $this->getProperty('id', false);
        $this->resource = $this->modx->getObject('MODX\Revolution\modResource', $id);

        return !empty($this->resource)
            && $this->resource->get('createdby') == $this->modx->user->id;
    }

    public function initialize()
    {
        $id = $this->getProperty('id', false);
        if (empty($id)) {
            return $this->modx->lexicon('resource_err_ns');
        }
        if (empty($this->resource)) {
            $this->resource = $this->modx->getObject('MODX\Revolution\modResource', $id);
        }
        if (empty($this->resource)) {
            return $this->modx->lexicon('resource_err_nfs', array('id' => $id));
        }
        if ($this->resource->get('createdby') != $this->modx->user->id) {
            return $this->modx->lexicon('permission_denied');
        }
        $this->deletedTime = time();

        return true;
    }
}
