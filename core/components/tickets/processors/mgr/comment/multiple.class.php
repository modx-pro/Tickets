<?php

class TicketCommentMultipleProcessor extends modProcessor
{
    public $permission = 'comment_save';


    /**
     * @return array|string
     */
    public function process()
    {
        if (!$method = $this->getProperty('method', false)) {
            return $this->failure();
        }
        // Never dispatch arbitrary processor names from request input.
        if (!in_array($method, array('publish', 'unpublish', 'delete', 'undelete', 'remove'), true)) {
            return $this->failure($this->modx->lexicon('access_denied'));
        }
        $ids = json_decode($this->getProperty('ids'), true);
        if (empty($ids)) {
            return $this->success();
        }

        /** @var Tickets $Tickets */
        $Tickets = $this->modx->getService('Tickets');

        foreach ($ids as $id) {
            /** @var modProcessorResponse $response */
            $response = $Tickets->runProcessor('mgr/comment/' . $method, array('id' => $id));
            if ($response->isError()) {
                return $response->getResponse();
            }
        }

        return $this->success();
    }

}

return 'TicketCommentMultipleProcessor';