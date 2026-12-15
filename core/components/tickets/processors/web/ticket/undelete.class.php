<?php

namespace Tickets\Processors\Web\Ticket;

class Undelete extends \MODX\Revolution\Processors\Resource\Undelete
{
    public $classKey = 'tickets\Model\Ticket';
    /** @var \MODX\Revolution\modResource $resource */
    public $resource;
    public $permission = 'ticket_delete';

    /**
     * Frontend tickets are undeleted by the user who deleted them
     * (legacy MODX 2 semantics). The MODX 3 core Undelete processor
     * additionally requires undelete_document and a resource ACL
     * policy (save+undelete), which regular ticket authors do not
     * hold; both checks move here so the deleter rule stays the
     * single gate, while process() (locks, cache) stays in the
     * core class.
     *
     * @return bool
     */
    public function checkPermissions()
    {
        $id = $this->getProperty('id', false);
        $this->resource = $this->modx->getObject('MODX\Revolution\modResource', $id);

        return !empty($this->resource)
            && $this->resource->get('deletedby') == $this->modx->user->id;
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
        if ($this->resource->get('deletedby') != $this->modx->user->id) {
            return $this->modx->lexicon('permission_denied');
        }

        return true;
    }
}
