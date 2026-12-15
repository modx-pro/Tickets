<?php
include_once('upload.class.php');

class TicketFileUploadCommentProcessor extends TicketFileUploadProcessor
{
    public $permission = 'comment_file_upload';
    protected $class = 'TicketComment';


    public function initialize()
    {
        if (!$this->modx->hasPermission($this->permission)) {
            return $this->modx->lexicon('access_denied');
        }

        $tid = (int)$this->getProperty('tid');
        if (!$this->ticket = $this->modx->getObject('TicketComment', $tid)) {
            $this->ticket = $this->modx->newObject('TicketComment');
            $this->ticket->set('id', 0);
        } elseif ($this->ticket->get('createdby') != $this->modx->user->id
            && !$this->modx->user->isMember('Administrator')
        ) {
            return $this->modx->lexicon('access_denied');
        }

        // Server-configured source only (see TicketFileUploadProcessor).
        $sourceId = (int)$this->modx->getOption('tickets.source_default', null,
            $this->modx->getOption('default_media_source'));
        if ($sourceId) {
            /** @var modMediaSource $mediaSource */
            $mediaSource = $this->modx->getObject('sources.modMediaSource', $sourceId);
            if ($mediaSource) {
                $mediaSource->set('ctx', $this->modx->context->key);
                if ($mediaSource->initialize()) {
                    $this->mediaSource = $mediaSource;
                }
            }
        }

        if (!$this->mediaSource) {
            return $this->modx->lexicon('ticket_err_source_initialize');
        }

        $this->class = 'TicketComment';

        return true;
    }
}

return 'TicketFileUploadCommentProcessor';