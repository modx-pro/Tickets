<?php

namespace Tickets\Processors\Web\Thread;

use PDO;

class Get extends \MODX\Revolution\Processors\Processor
{
    public $objectType = 'TicketThread';
    public $classKey = 'tickets\Model\TicketThread';
    public $languageTopics = array('tickets:default');
    /** @var \tickets\Model\TicketThread $object */
    private $object;
    private $comments;
    private $total = 0;


    /**
     * @return bool
     */
    public function initialize()
    {
        $thread = $this->getProperty('thread');
        if (!$this->object = $this->modx->getObject($this->classKey, array('name' => $thread))) {
            // Reads never create threads: an unsaved stub yields an
            // empty list below. Threads are created by the snippet
            // on render (and by comment creation flows).
            $this->object = $this->modx->newObject($this->classKey);
            $this->object->fromArray(array(
                'name' => $thread,
                'createdby' => $this->modx->user->get('id'),
                'createdon' => date('Y-m-d H:i:s'),
                'resource' => $this->modx->resource ? $this->modx->resource->get('id') : 0,
            ));
        } else {
            if ($this->object->deleted == 1) {
                $this->modx->error->message = $this->modx->lexicon('ticket_thread_err_deleted');

                return false;
            }
        }

        return true;
    }


    /**
     * @return string
     */
    public function process()
    {
        $this->getComments();
        $this->checkCommentLast();
        if (filter_var($this->getProperty('tree', true), FILTER_VALIDATE_BOOLEAN)) {
            $this->buildTree();
        }

        return $this->cleanup();
    }


    /**
     *
     */
    public function getComments()
    {
        $res = array();
        $result = null;
        $q = $this->modx->newQuery('tickets\Model\TicketComment');
        // Web output must not leak raw text or personal fields
        // (email/ip) of comment authors.
        // Exclude mode (5th arg): select all comment fields except
        // raw/email/ip (see the leak note above).
        $q->select($this->modx->getSelectColumns('tickets\Model\TicketComment', 'TicketComment', '', array('raw', 'email', 'ip'), true));
        $q->select($this->modx->getSelectColumns('MODX\Revolution\modUserProfile', 'modUserProfile', '', array('id', 'email', 'sessionid'), true));
        $q->select('`TicketThread`.`resource`');
        $q->select('`modUser`.`username`');
        $q->leftJoin('MODX\Revolution\modUser', 'modUser', '`TicketComment`.`createdby` = `modUser`.`id`');
        $q->leftJoin('MODX\Revolution\modUserProfile', 'modUserProfile',
            '`TicketComment`.`createdby` = `modUserProfile`.`internalKey`');
        $q->leftJoin('tickets\Model\TicketThread', 'TicketThread', '`TicketThread`.`id` = `TicketComment`.`thread`');
        $q->where(array('thread' => $this->object->id, 'published' => 1, 'deleted' => 0));
        $q->sortby('TicketComment.id', 'ASC');
        if ($q->prepare() && $q->stmt->execute()) {
            while ($row = $q->stmt->fetch(PDO::FETCH_ASSOC)) {
                $res[$row['id']] = $row;
            }
            $this->total = count($res);
            $this->comments = $res;
        }
    }


    /**
     *
     */
    public function checkCommentLast()
    {
        if (empty($this->comments)) {
            return;
        }
        if (!$this->object->get('comment_last') && $key = key(array_slice($this->comments, -1, 1, true))) {
            $comment = $this->comments[$key];
            $this->object->fromArray(array(
                'comment_last' => $key,
                'comment_time' => $comment['createdon'],
            ));
            $this->object->save();
        }
    }


    /**
     *
     */
    public function buildTree()
    {
        $data = $this->comments;
        $this->comments = array();
        foreach ($data as $id => &$row) {
            if (empty($row['parent']) || !isset($data[$row['parent']])) {
                // Orphaned by the published/deleted filter: show as top-level
                $this->comments[$id] = &$row;
            } else {
                $data[$row['parent']]['children'][$id] = &$row;
            }
        }
    }


    /**
     * @return string
     */
    public function cleanup()
    {
        return $this->outputArray($this->comments ?: array(), $this->total);
    }


    /**
     * @return array
     */
    public function getLanguageTopics()
    {
        return $this->languageTopics;
    }

}
