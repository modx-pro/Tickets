<?php

namespace Tickets\Processors\Mgr\Comment;

class GetUnpublishedCount extends \MODX\Revolution\Processors\Processor
{
    public $permission = 'comment_save';
    public $languageTopics = array('tickets:default');

    public function process()
    {
        $c = $this->modx->newQuery('tickets\Model\TicketComment');
        $c->where(array(
            'published' => 0,
            'deleted' => 0,
        ));
        if ($parents = $this->getProperty('parents')) {
            if (!is_array($parents)) {
                $parents = explode(',', $parents);
            }
            $parents = array_filter(array_map('intval', $parents));
            if (!empty($parents)) {
                $c->leftJoin('tickets\Model\TicketThread', 'Thread');
                $c->where(array('Thread.resource:IN' => $parents));
            }
        }
        $count = $this->modx->getCount('tickets\Model\TicketComment', $c);

        return $this->success('', array('count' => (int)$count));
    }
}

