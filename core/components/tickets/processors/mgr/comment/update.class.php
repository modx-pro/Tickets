<?php

namespace Tickets\Processors\Mgr\Comment;

class Update extends \MODX\Revolution\Processors\Model\UpdateProcessor
{
    /** @var TicketComment $object */
    public $object;
    public $objectType = 'TicketComment';
    public $classKey = 'tickets\Model\TicketComment';
    public $languageTopics = array('tickets:default');
    public $beforeSaveEvent = 'OnBeforeCommentSave';
    public $afterSaveEvent = 'OnCommentSave';
    public $permission = 'comment_save';
    protected $old_thread = 0;


    /**
     * @return bool|null|string
     */
    public function beforeSet()
    {
        if (!$this->getProperty('name')) {
            $this->unsetProperty('name');
        }
        if (!$this->getProperty('email')) {
            $this->unsetProperty('email');
        }
        if (!trim($this->getProperty('text'))) {
            return $this->modx->lexicon('ticket_err_empty');
        }

        $this->old_thread = $this->object->get('thread');
        $parent = $this->getProperty('parent');
        // New parent is in other thread
        if ($parent != 0 && $parent != $this->object->get('parent')) {
            if ($parent = $this->modx->getObject('tickets\Model\TicketComment', array('id' => (int)$parent))) {
                $this->setProperty('thread', $parent->get('thread'));
            }
        }
        $this->unsetProperty('action');

        return parent::beforeSet();
    }


    /**
     * @return bool
     */
    public function beforeSave()
    {
        $text = $this->getProperty('text');

        /** @var Tickets $Tickets */
        $Tickets = $this->modx->getService('tickets');
        if (!($Tickets instanceof \Tickets\Tickets)) {
            $this->modx->log(\MODX\Revolution\modX::LOG_LEVEL_ERROR, '[Tickets] Could not load Tickets service in mgr TicketCommentUpdateProcessor.');
            return $this->modx->lexicon('tickets_err_unknown');
        }
        if (!$this->modx->getObject('MODX\Revolution\modSnippet', array('name' => 'Jevix'))) {
            $this->modx->log(\MODX\Revolution\modX::LOG_LEVEL_ERROR, '[Tickets] Could not load Jevix snippet in mgr TicketCommentUpdateProcessor.');
            return $this->modx->lexicon('err_no_jevix');
        }
        $cleanText = $Tickets->Jevix($text, 'Comment');
        if ($cleanText === false || trim($cleanText) === '') {
            return $this->modx->lexicon('err_no_jevix');
        }
        $this->object->fromArray(array(
            'editedon' => time(),
            'editedby' => $this->modx->user->id,
            'text' => $cleanText,
            'raw' => $text,
        ));

        return parent::beforeSave();
    }


    /**
     * @return bool
     */
    public function afterSave()
    {
        $new_thread = $this->object->get('thread');
        if ($this->old_thread != $new_thread) {
            $this->object->changeThread($this->old_thread, $new_thread);
        } else {
            $this->object->clearTicketCache();
        }

        return parent::afterSave();
    }

}

