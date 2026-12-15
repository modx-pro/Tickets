<?php

namespace Tickets\Processors\Web\File;

class Upload extends \MODX\Revolution\Processors\ModelProcessor
{
    public $objectType = 'TicketFile';
    public $classKey = 'tickets\Model\TicketFile';
    public $languageTopics = array('tickets:default');
    public $permission = 'ticket_file_upload';
    /** @var \MODX\Revolution\Sources\modMediaSource $mediaSource */
    public $mediaSource;
    /** @var \tickets\Model\Ticket $ticket */
    protected $ticket = 0;
    protected $class = 'tickets\Model\Ticket';


    public function initialize()
    {
        if (!$this->modx->hasPermission($this->permission)) {
            return $this->modx->lexicon('access_denied');
        }

        $tid = (int)$this->getProperty('tid');
        if (!$this->ticket = $this->modx->getObject('tickets\\Model\\Ticket', $tid)) {
            $this->ticket = $this->modx->newObject('tickets\\Model\\Ticket');
            $this->ticket->set('id', 0);
        } elseif (!$this->isAllowedOwner($this->ticket)) {
            return $this->modx->lexicon('access_denied');
        }

        // The media source is server-configured only (initialized
        // Tickets service config, then system settings); a
        // request-supplied `source` must never select an arbitrary
        // (e.g. web-accessible) source.
        $sourceId = $this->resolveSourceId();
        if ($sourceId) {
            /** @var \MODX\Revolution\Sources\modMediaSource $mediaSource */
            $mediaSource = $this->modx->getObject('MODX\\Revolution\\Sources\\modMediaSource', $sourceId);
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

        // The service passes FQCN class names; the legacy short
        // names are still accepted and normalized.
        $class = $this->getProperty('class', 'tickets\\Model\\Ticket');
        $classMap = array(
            'Ticket' => 'tickets\\Model\\Ticket',
            'tickets\\Model\\Ticket' => 'tickets\\Model\\Ticket',
            'TicketComment' => 'tickets\\Model\\TicketComment',
            'tickets\\Model\\TicketComment' => 'tickets\\Model\\TicketComment',
        );
        if (!isset($classMap[$class])) {
            return $this->modx->lexicon('access_denied');
        }
        $this->class = $classMap[$class];

        return true;
    }


    /**
     * @param \tickets\Model\Ticket $object
     *
     * @return bool
     */
    protected function isAllowedOwner($object)
    {
        if ($this->modx->user->get('sudo') || $this->modx->user->isMember('Administrator')
            || $this->modx->hasPermission('edit_document')
        ) {
            return true;
        }
        $createdBy = (int)$object->get('createdby');

        return $createdBy > 0 && $createdBy === (int)$this->modx->user->id;
    }


    /**
     * @return int
     */
    protected function resolveSourceId()
    {
        $Tickets = $this->modx->getService('tickets');
        if ($Tickets instanceof \Tickets\Tickets && !empty($Tickets->config['source'])) {
            return (int)$Tickets->config['source'];
        }

        return (int)$this->modx->getOption('tickets.source_default', null,
            $this->modx->getOption('default_media_source'));
    }


    public function process()
    {
        if (!$data = $this->handleFile()) {
            return $this->failure($this->modx->lexicon('ticket_err_file_ns'));
        }

        $properties = $this->mediaSource->getPropertyList();
        if (!empty($properties['maxUploadSize']) && $data['size'] > $properties['maxUploadSize']) {
            @unlink($data['tmp_name']);
            return $this->failure($this->modx->lexicon('ticket_err_file_size'));
        }
        $tmp = explode('.', $data['name']);
        $extension = strtolower(end($tmp));

        $image_extensions = $allowed_extensions = array();
        if (!empty($properties['imageExtensions'])) {
            $image_extensions = array_map('trim', explode(',', strtolower($properties['imageExtensions'])));
        }
        if (!empty($properties['allowedFileTypes'])) {
            $allowed_extensions = array_map('trim', explode(',', strtolower($properties['allowedFileTypes'])));
        }
        // Fail closed: without an allowlist on the configured source
        // only (safe) image extensions are accepted; with neither
        // list configured, fall back to the same hardcoded image
        // list the snippets use.
        $effective_extensions = !empty($allowed_extensions)
            ? $allowed_extensions
            : (!empty($image_extensions) ? $image_extensions : array('jpg', 'jpeg', 'png', 'gif'));
        if (!in_array($extension, $effective_extensions)) {
            @unlink($data['tmp_name']);
            return $this->failure($this->modx->lexicon('ticket_err_file_ext'));
        } elseif (in_array($extension, $image_extensions)) {
            $type = 'image';
        } else {
            $type = $extension;
        }

        $path = '0/';
        $filename = !empty($properties['imageNameType']) && $properties['imageNameType'] == 'friendly' && $this->class == 'tickets\\Model\\Ticket'
            ? $this->ticket->cleanAlias($data['name'])
            : $data['hash'] . '.' . $extension;
        if (strpos($filename, '.' . $extension) === false) {
            $filename .= '.' . $extension;
        }
        // Check for existing file
        $where = $this->modx->newQuery($this->classKey, array('class' => $this->class));
        if (!empty($this->ticket->id)) {
            $where->andCondition(array('parent:IN' => array(0, $this->ticket->id)));
        } else {
            $where->andCondition(array('parent' => 0));
        }
        $where->andCondition(array('file' => $filename, 'OR:hash:=' => $data['hash']), null, 1);
        if ($this->modx->getCount($this->classKey, $where)) {
            @unlink($data['tmp_name']);

            return $this->failure($this->modx->lexicon('ticket_err_file_exists', array('file' => $data['name'])));
        }

        // Check for files limit
        if ($filesLimit = $this->modx->getOption('tickets.max_files_upload')) {
            $where = $this->modx->newQuery($this->classKey, array('class' => $this->class));
            if (!empty($this->ticket->id)) {
                $where->andCondition(array('parent:IN' => array(0, $this->ticket->id)));
            } else {
                $where->andCondition(array('parent' => 0));
            }
            $where->andCondition(array('createdby' => $this->modx->user->id));
            if ($this->modx->getCount($this->classKey, $where) >= $filesLimit) {
                @unlink($data['tmp_name']);

                return $this->failure($this->modx->lexicon('ticket_err_files_limit', array('limit' => $filesLimit)));
            }
        }

        /** @var \tickets\Model\TicketFile $uploaded_file */
        $uploaded_file = $this->modx->newObject('tickets\\Model\\TicketFile', array(
            'parent' => empty($this->ticket->id) ? 0 : $this->ticket->id,
            'name' => $data['name'],
            'file' => $filename,
            'path' => $path,
            'source' => $this->mediaSource->get('id'),
            'type' => $type,
            'createdon' => date('Y-m-d H:i:s'),
            'createdby' => $this->modx->user->id,
            // thumb is NOT NULL without a default: leaving it unset
            // makes the insert fail outright on strict-mode MySQL
            // (the processor ignores save()'s result, so uploads
            // appeared to succeed but no row was persisted).
            'thumb' => '',
            'deleted' => 0,
            'hash' => $data['hash'],
            'size' => $data['size'],
            'class' => $this->class,
            'properties' => $data['properties'],
        ));

        $this->mediaSource->createContainer($uploaded_file->get('path'), '/');
        $this->mediaSource->errors = array();
        if ($this->mediaSource instanceof \MODX\Revolution\Sources\modFileMediaSource) {
            $upload = $this->mediaSource->createObject($uploaded_file->get('path'), $uploaded_file->get('file'), file_get_contents($data['tmp_name']));
        } else {
            $data['name'] = $filename;
            $upload = $this->mediaSource->uploadObjectsToContainer($uploaded_file->get('path'), array($data));
        }
        @unlink($data['tmp_name']);

        if ($upload) {
            $url = $this->mediaSource->getObjectUrl($uploaded_file->get('path') . $uploaded_file->get('file'));
            $uploaded_file->set('url', $url);
            $uploaded_file->save();
            $uploaded_file->generateThumbnails($this->mediaSource);

            return $this->success('', $uploaded_file);
        } else {
            $this->modx->log(\MODX\Revolution\modX::LOG_LEVEL_ERROR,
                '[Tickets] Could not save file: ' . print_r($this->mediaSource->getErrors(), 1));

            return $this->failure($this->modx->lexicon('ticket_err_file_save'));
        }
    }


    /**
     * @return array|bool
     */
    public function handleFile()
    {
        $tf = tempnam(MODX_BASE_PATH, 'tkt_');

        // Only real HTTP uploads are accepted here. Fetching local
        // files or URLs based on a request property would allow
        // reading arbitrary files (config, /etc/passwd) and SSRF.
        if (!empty($_FILES['file']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
            $name = preg_replace('/[\x00-\x1F\x7F"\'<>`]/', '_', basename($_FILES['file']['name']));
            move_uploaded_file($_FILES['file']['tmp_name'], $tf);
        }

        clearstatcache(true, $tf);
        if (file_exists($tf) && !empty($name) && $size = filesize($tf)) {
            $res = fopen($tf, 'r');
            $hash = sha1(fread($res, 8192));
            fclose($res);
            $data = array(
                'name' => $name,
                'tmp_name' => $tf,
                'hash' => $hash,
                'size' => $size,
                'properties' => array(
                    'size' => $size,
                ),
            );
            $info = @getimagesize($tf);
            if (is_array($info)) {
                $data['properties'] = array_merge(
                    $data['properties'],
                    array(
                        'width' => $info[0],
                        'height' => $info[1],
                        'bits' => $info['bits'],
                        'mime' => $info['mime'],
                    )
                );
            }

            return $data;
        } else {
            unlink($tf);

            return false;
        }
    }

}

