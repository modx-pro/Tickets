<?php

namespace Tickets\Processors\Mgr\Comment;

class Multiple extends \MODX\Revolution\Processors\Processor
{


    /**
     * @return array|string
     */
    public function process()
    {
        if (!$method = $this->getProperty('method', false)) {
            return $this->failure();
        }
        // Never dispatch arbitrary processor names from request input.
        $dispatch = array(
            'publish' => 'Tickets\\Processors\\Mgr\\Comment\\Publish',
            'unpublish' => 'Tickets\\Processors\\Mgr\\Comment\\Unpublish',
            'delete' => 'Tickets\\Processors\\Mgr\\Comment\\Delete',
            'undelete' => 'Tickets\\Processors\\Mgr\\Comment\\Undelete',
            'remove' => 'Tickets\\Processors\\Mgr\\Comment\\Remove',
        );
        if (!isset($dispatch[$method]) || !$this->modx->user->hasSessionContext('mgr')) {
            return $this->failure($this->modx->lexicon('access_denied'));
        }
        $ids = json_decode($this->getProperty('ids'), true);
        if (empty($ids)) {
            return $this->success();
        }

        /** @var \Tickets\Tickets $Tickets */
        $Tickets = $this->modx->getService('tickets');
        if (!($Tickets instanceof \Tickets\Tickets)) {
            return $this->failure($this->modx->lexicon('tickets_err_unknown'));
        }

        foreach ($ids as $id) {
            /** @var \MODX\Revolution\Processors\ProcessorResponse $response */
            $response = $Tickets->runProcessor($dispatch[$method], array('id' => $id));
            if ($response->isError()) {
                return $response->getResponse();
            }
        }

        return $this->success();
    }

}

