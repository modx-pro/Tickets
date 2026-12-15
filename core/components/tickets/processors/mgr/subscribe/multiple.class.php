<?php

namespace Tickets\Processors\Mgr\Subscribe;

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
            'unsubscribe' => 'Tickets\\Processors\\Mgr\\Subscribe\\Unsubscribe',
        );
        if (!isset($dispatch[$method]) || !$this->modx->user->hasSessionContext('mgr')) {
            return $this->failure($this->modx->lexicon('access_denied'));
        }
        $ids = json_decode($this->getProperty('ids'), true);
        $parents = intval($this->getProperty('parents'));

        if (empty($ids) || empty($parents)) {
            return $this->success();
        }

        /** @var \Tickets\Tickets $Tickets */
        $Tickets = $this->modx->getService('tickets');
        if (!($Tickets instanceof \Tickets\Tickets)) {
            return $this->failure($this->modx->lexicon('tickets_err_unknown'));
        }

        /** @var \MODX\Revolution\Processors\ProcessorResponse $response */
        $response = $Tickets->runProcessor($dispatch[$method], array('ids' => $ids, 'parents' => $parents));
        if ($response->isError()) {
            return $response->getResponse();
        }

        return $this->success();
    }

}

