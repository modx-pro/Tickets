<?php

namespace Tickets\Processors\Mgr\Comment;

class GetList extends \MODX\Revolution\Processors\Model\GetListProcessor
{
    public $objectType = 'TicketComment';
    public $classKey = 'tickets\Model\TicketComment';
    public $permission = 'comment_save';
    public $languageTopics = array('tickets:default');
    public $defaultSortField = 'createdon';
    public $defaultSortDirection = 'DESC';


    /**
     * @param xPDOQuery $c
     *
     * @return xPDOQuery
     */
    public function prepareQueryBeforeCount(\xPDO\Om\xPDOQuery $c)
    {
        /* Get all comments by section */
        if ($section = (int)$this->getProperty('section')) {
            if ($section = $this->modx->getObject('MODX\Revolution\modResource', $section)) {
                $parents = $this->modx->getChildIds($section->get('id'), 1,
                    array('context' => $section->get('context_key')));
                if (empty($parents)) {
                    $parents = array('0');
                }
                $c->where(array('Thread.resource:IN' => $parents));
            }
        } /* OR get all comments by threads list */
        elseif ($threads = $this->getProperty('threads')) {
            if (!is_array($threads)) {
                $threads = explode(',', $threads);
            }
            if (!empty($threads)) {
                $c->where(array('TicketComment.thread:IN' => $threads));
            }
        } /* OR get all comments by tickets list */
        elseif ($parents = $this->getProperty('parents')) {
            if (!is_array($parents)) {
                $parents = explode(',', $parents);
            }
            if (!empty($parents)) {
                $c->where(array('Thread.resource:IN' => $parents));
            }
        } /* OR get all comments */
        else {
            //$c->where(array('Thread.resource:!=' => 0));
        }

        if ($query = $this->getProperty('query', null)) {
            $query = trim($query);
            $digits = preg_replace('/\D+/', '', $query);
            if (is_numeric($query)) {
                // id/parent exact + body search for phone-like numeric queries
                $c->where(array(
                    'TicketComment.id:=' => $query,
                    'OR:TicketComment.parent:=' => $query,
                    'OR:TicketComment.text:LIKE' => '%' . $query . '%',
                    'OR:TicketComment.raw:LIKE' => '%' . $query . '%',
                ));
            } elseif ($digits !== '' && strlen($digits) >= 7 && preg_match('/^[\d\s\+\-\(\)]+$/', $query)) {
                // Match formatted query and digits-only body variants
                $escQuery = '%' . str_replace(array('%', '_'), array('\\%', '\\_'), $query) . '%';
                $escDigits = '%' . str_replace(array('%', '_'), array('\\%', '\\_'), $digits) . '%';
                $c->where(
                    '(TicketComment.text LIKE ' . $this->modx->quote($escQuery)
                    . ' OR TicketComment.raw LIKE ' . $this->modx->quote($escQuery)
                    . ' OR TicketComment.text LIKE ' . $this->modx->quote($escDigits)
                    . ' OR TicketComment.raw LIKE ' . $this->modx->quote($escDigits) . ')'
                );
            } else {
                $c->where(array(
                    'TicketComment.text:LIKE' => '%' . $query . '%',
                    'OR:TicketComment.raw:LIKE' => '%' . $query . '%',
                    'OR:TicketComment.name:LIKE' => '%' . $query . '%',
                    'OR:TicketComment.email:LIKE' => '%' . $query . '%',
                ));
            }
        }

        $c->leftJoin('tickets\Model\TicketThread', 'Thread');
        $c->leftJoin('MODX\Revolution\modUser', 'User');
        $c->leftJoin('MODX\Revolution\modUserProfile', 'UserProfile');
        $c->leftJoin('MODX\Revolution\modResource', 'Resource', 'Thread.resource = Resource.id');
        $c->select($this->modx->getSelectColumns('tickets\Model\TicketComment', 'TicketComment'));
        $c->select(array(
            'Thread.resource',
            'Thread.properties',
            'thread_name' => 'Thread.name',
            'User.username',
            'UserProfile.fullname',
            'Resource.pagetitle',
            'Resource.context_key',
        ));
        $c->groupby('TicketComment.id');

        return $c;
    }


    /**
     * @param xPDOObject $object
     *
     * @return array
     */
    public function prepareRow(\xPDO\Om\xPDOObject $object)
    {
        $array = parent::prepareRow($object);

        $array['text'] = strip_tags(html_entity_decode($array['text'], ENT_QUOTES, 'UTF-8'));
        if (!empty($array['fullname'])) {
            $array['name'] = $array['fullname'];
        } elseif (!empty($array['username'])) {
            $array['name'] = $array['username'];
        }
        if (!empty($array['properties']['threadUrl'])) {
            $array['preview_url'] = $array['properties']['threadUrl'];
        } elseif (!empty($array['resource'])) {
            $this->modx->getContext($array['context_key']);
            $array['preview_url'] = $this->modx->makeUrl($array['resource'], $array['context_key']);
        }
        unset($array['properties']);

        $array['actions'] = array();

        // Reply
        if ($this->getProperty('threads') || $this->getProperty('parents')) {
            $array['actions'][] = array(
                'cls' => '',
                'icon' => 'icon icon-reply',
                'title' => $this->modx->lexicon('tickets_action_reply'),
                'action' => 'replyComment',
                'button' => true,
                'menu' => true,
            );
        }

        // Edit
        $array['actions'][] = array(
            'cls' => '',
            'icon' => 'icon icon-edit',
            'title' => $this->modx->lexicon('tickets_action_edit'),
            'action' => 'editComment',
            'button' => empty($array['deleted']) || !empty($array['published']),
            'menu' => true,
        );

        // View
        if (!empty($array['preview_url']) && !empty($array['published']) && empty($array['deleted'])) {
            $array['actions'][] = array(
                'cls' => '',
                'icon' => 'icon icon-eye',
                'title' => $this->modx->lexicon('tickets_action_view'),
                'action' => 'viewComment',
                'button' => true,
                'menu' => true,
            );
        }

        // Publish
        if (!$array['published']) {
            $array['actions'][] = array(
                'cls' => '',
                'icon' => 'icon icon-power-off action-green',
                'title' => $this->modx->lexicon('tickets_action_publish'),
                'multiple' => $this->modx->lexicon('tickets_action_publish'),
                'action' => 'publishComment',
                'button' => true,
                'menu' => true,
            );
        } else {
            $array['actions'][] = array(
                'cls' => '',
                'icon' => 'icon icon-power-off action-gray',
                'title' => $this->modx->lexicon('tickets_action_unpublish'),
                'multiple' => $this->modx->lexicon('tickets_action_unpublish'),
                'action' => 'unpublishComment',
                'button' => false,
                'menu' => true,
            );
        }

        // Delete
        if (!$array['deleted']) {
            $array['actions'][] = array(
                'cls' => '',
                'icon' => 'icon icon-trash-o action-yellow',
                'title' => $this->modx->lexicon('tickets_action_delete'),
                'multiple' => $this->modx->lexicon('tickets_action_delete'),
                'action' => 'deleteComment',
                'button' => false,
                'menu' => true,
            );
        } else {
            $array['actions'][] = array(
                'cls' => '',
                'icon' => 'icon icon-undo action-green',
                'title' => $this->modx->lexicon('tickets_action_undelete'),
                'multiple' => $this->modx->lexicon('tickets_action_undelete'),
                'action' => 'undeleteComment',
                'button' => true,
                'menu' => true,
            );
        }

        $array['actions'][] = array(
            'cls' => '',
            'icon' => 'icon icon-trash-o action-red',
            'title' => $this->modx->lexicon('tickets_action_remove'),
            'multiple' => $this->modx->lexicon('tickets_action_remove'),
            'action' => 'removeComment',
            'button' => false,
            'menu' => true,
        );

        // Menu
        $array['actions'][] = array(
            'cls' => '',
            'icon' => 'icon icon-cog actions-menu',
            'menu' => false,
            'button' => true,
            'action' => 'showMenu',
            'type' => 'menu',
        );

        return $array;
    }

}

