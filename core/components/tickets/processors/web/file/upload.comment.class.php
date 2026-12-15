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
        } elseif (!$this->isAllowedOwner($this->ticket)) {
            return $this->modx->lexicon('access_denied');
        }

        // Server-configured source only (see TicketFileUploadProcessor).
        $sourceId = $this->resolveSourceId();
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


    /**
     * Guest comments have createdby=0: their owner is proven by the
     * session record created when the comment was posted.
     *
     * @param TicketComment $object
     *
     * @return bool
     */
    protected function isAllowedOwner($object)
    {
        if (parent::isAllowedOwner($object)) {
            return true;
        }

        return (int)$object->get('createdby') === 0
            && isset($_SESSION['TicketComments']['ids'][$object->get('id')]);
    }
}

return 'TicketFileUploadCommentProcessor';