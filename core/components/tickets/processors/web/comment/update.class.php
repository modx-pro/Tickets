<?php

namespace Tickets\Processors\Web\Comment;

class Update extends \MODX\Revolution\Processors\Model\UpdateProcessor
{
    /** @var TicketComment $object */
    public $object;
    public $objectType = 'TicketComment';
    public $classKey = 'tickets\Model\TicketComment';
    public $languageTopics = array('tickets:default');
    public $permission = 'comment_save';
    public $beforeSaveEvent = 'OnBeforeCommentSave';
    public $afterSaveEvent = 'OnCommentSave';
    private $guest = false;


    /**
     * @return bool
     */
    public function checkPermissions()
    {
        // Guest mode from server-side Tickets config only (see the
        // create processor): authenticated users always need the
        // comment_save permission.
        $isGuestRequest = !$this->modx->user->isAuthenticated($this->modx->context->key);
        $this->guest = $isGuestRequest && $this->configAllowsGuest();

        return !empty($this->permission) && !$this->guest
            ? $this->modx->hasPermission($this->permission)
            : true;
    }


    /**
     * Server-side Tickets configuration value (see the create
     * processor): initialized service config first, then the thread
     * properties persisted by the snippet. Never request properties.
     *
     * @param string $key
     * @param mixed $default
     *
     * @return mixed
     */
    private function ticketsConfigValue($key, $default = null)
    {
        // Thread properties first (persisted by the snippet at render
        // time from server-side config): the container-provided
        // Tickets instance carries constructor defaults only, so its
        // allowGuest=false would shadow the snippet configuration.
        $threadName = $this->getProperty('thread');
        if ($threadName) {
            $thread = $this->modx->getObject('tickets\Model\TicketThread', array('name' => $threadName));
            if ($thread) {
                $properties = $thread->get('properties');
                if (is_array($properties) && array_key_exists($key, $properties)) {
                    return $properties[$key];
                }
            }
        }

        $Tickets = $this->modx->getService('tickets');
        if ($Tickets instanceof \Tickets\Tickets && array_key_exists($key, $Tickets->config)) {
            return $Tickets->config[$key];
        }

        return $default;
    }


    /**
     * @return bool
     */
    private function configAllowsGuest()
    {
        return !empty($this->ticketsConfigValue('allowGuest'));
    }


    /**
     * @return bool|null|string
     */
    public function beforeSet()
    {
        $time = time() - strtotime($this->object->get('createdon'));
        $ip = $this->modx->request->getClientIp();

        if (!$this->modx->getCount('tickets\Model\TicketThread',
            array('name' => $this->getProperty('thread'), 'deleted' => 0, 'closed' => 0))
        ) {
            return $this->modx->lexicon('ticket_err_wrong_thread');
        }

        // Ownership checks are independent of the reply/time/state
        // checks below: the previous elseif chain let the guest
        // branch skip all of them.
        $authenticated = $this->modx->user->isAuthenticated($this->modx->context->key);
        if ($authenticated) {
            if ($this->object->get('createdby') != $this->modx->user->id) {
                return $this->modx->lexicon('ticket_comment_err_wrong_user');
            }
        } else {
            $configAllowsGuestEdit = !empty($this->ticketsConfigValue('allowGuest'))
                && !empty($this->ticketsConfigValue('allowGuestEdit'));
            if (!$configAllowsGuestEdit) {
                return $this->modx->lexicon('ticket_comment_err_guest_edit');
            } elseif (!isset($_SESSION['TicketComments']['ids'][$this->object->get('id')])) {
                // Same ownership proof Tickets::getComment() requires:
                // this session created the comment (IP alone is shared).
                return $this->modx->lexicon('ticket_comment_err_wrong_user');
            } elseif ($this->object->get('ip') != $ip['ip']) {
                return $this->modx->lexicon('ticket_comment_err_wrong_guest_ip');
            }
        }
        if ($this->modx->getCount('tickets\Model\TicketComment', array('parent' => $this->object->get('id')))) {
            return $this->modx->lexicon('ticket_comment_err_has_replies');
        } elseif ($time >= $this->modx->getOption('tickets.comment_edit_time', null, 600)) {
            return $this->modx->lexicon('ticket_comment_err_no_time');
        } elseif ($this->object->get('deleted')) {
            return $this->modx->lexicon('ticket_err_deleted_comment');
        } elseif (!$this->object->get('published')) {
            return $this->modx->lexicon('ticket_err_unpublished_comment');
        }

        // Required fields from server-side config, never from the request
        $requiredFields = array_map('trim', explode(',', (string)$this->ticketsConfigValue('requiredFields', 'name,email')));
        foreach ($requiredFields as $field) {
            $value = $this->modx->stripTags(trim($this->getProperty($field)));
            if (empty($value)) {
                $value = $this->object->get($field);
            }
            if ($field == 'email' && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                $this->setProperty('email', '');
                $this->addFieldError($field, $this->modx->lexicon('ticket_comment_err_email'));
            } else {
                if ($field == 'email') {
                    $value = strtolower($value);
                }
                $this->setProperty($field, $value);
            }
        }

        // Email is validated unconditionally when present (see create).
        $email = trim((string)$this->getProperty('email'));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->setProperty('email', '');
            $this->addFieldError('email', $this->modx->lexicon('ticket_comment_err_email'));
        }
        if (!$text = trim($this->getProperty('text'))) {
            return $this->modx->lexicon('ticket_comment_err_empty');
        }
        if (!$this->getProperty('email') && $this->modx->user->isAuthenticated($this->modx->context->key)) {
            return $this->modx->lexicon('ticket_comment_err_no_email');
        }

        // Additional properties
        $properties = $this->getProperties();
        $add = array();
        $meta = $this->modx->getFieldMeta('tickets\Model\TicketComment');
        foreach ($properties as $k => $v) {
            if (!isset($meta[$k])) {
                $add[$k] = $this->modx->stripTags($v);
            }
        }

        $this->properties = array(
            'text' => $text,
            'name' => $this->getProperty('name'),
            'email' => $this->getProperty('email'),
            'properties' => !empty($add)
                ? $add
                : $this->object->get('properties'),
        );
        $this->unsetProperty('action');
        $this->unsetProperty('raw');

        return parent::beforeSet();
    }


    /**
     * @return bool|string
     */
    public function beforeSave()
    {
        /** @var Tickets $Tickets */
        $Tickets = $this->modx->getService('tickets', 'Tickets', $this->modx->getOption('tickets.core_path', null,
            $this->modx->getOption('core_path') . 'components/tickets/') . 'model/tickets/'
        );
        if (!($Tickets instanceof \Tickets\Tickets)) {
            $this->modx->log(\MODX\Revolution\modX::LOG_LEVEL_ERROR, '[Tickets] Could not load Tickets service in TicketCommentUpdateProcessor.');
            return $this->modx->lexicon('tickets_err_unknown');
        }
        if (!$this->modx->getObject('MODX\Revolution\modSnippet', array('name' => 'Jevix'))) {
            $this->modx->log(\MODX\Revolution\modX::LOG_LEVEL_ERROR, '[Tickets] Could not load Jevix snippet in TicketCommentUpdateProcessor.');
            return $this->modx->lexicon('err_no_jevix');
        }

        $text = (string)$this->getProperty('text');
        $cleanText = trim($Tickets->Jevix($text, 'Comment'));
        if (empty($cleanText)) {
            return $this->modx->lexicon('ticket_comment_err_empty');
        }

        $this->object->fromArray(array(
            'text' => $cleanText,
            'raw' => $text,
        ));

        $this->object->fromArray(array(
            'editedon' => time(),
            'editedby' => $this->modx->user->isAuthenticated($this->modx->context->key)
                ? $this->modx->user->id
                : 0,
        ));

        if ($this->guest) {
            $_SESSION['TicketComments']['name'] = $this->object->get('name');
            $_SESSION['TicketComments']['email'] = $this->object->get('email');
        }

        return parent::beforeSave();
    }


    /**
     * @return bool
     */
    public function afterSave()
    {
        $this->object->clearTicketCache();
        $this->processFiles();
        return parent::afterSave();
    }

    /**
     * Add uploaded files to comment
     *
     * @return bool|int
     */
    public function processFiles()
    {
        $q = $this->modx->newQuery('tickets\Model\TicketFile');
        $q->where(array('class' => 'tickets\Model\TicketComment'));
        $q->andCondition(array('parent' => $this->object->id, 'createdby' => $this->modx->user->id), null, 1);
        $q->sortby('createdon', 'ASC');
        $collection = $this->modx->getIterator('tickets\Model\TicketFile', $q);

        $replace = array();
        $count = 0;
        /** @var TicketFile $item */
        foreach ($collection as $item) {
            if ($item->get('deleted')) {
                $replace[$item->get('url')] = '';
                $item->remove();
            } else {
                $old_url = $item->get('url');
                $item->set('parent', $this->object->id);
                $item->save();
                $replace[$old_url] = array(
                    'url' => $item->get('url'),
                    'thumb' => $item->get('thumb'),
                    'thumbs' => $item->get('thumbs'),
                );
                $count++;
            }
        }

        // Update ticket links
        if (!empty($replace)) {
            $array = array(
                'raw' => $this->object->get('raw'),
                'text' => $this->object->get('text'),
            );
            $update = false;
            foreach ($array as $field => $text) {
                $pcre = '#<a.*?>.*?</a>|<img.*?>#s';
                preg_match_all($pcre, $text, $matches);
                $src = $dst = array();
                foreach ($matches[0] as $tag) {
                    foreach ($replace as $from => $to) {
                        if (strpos($tag, $from) !== false) {
                            if (is_array($to)) {
                                $src[] = $from;
                                $dst[] = $to['url'];
                                if (empty($to['thumbs'])) {
                                    $to['thumbs'] = array($to['thumb']);
                                }
                                foreach ($to['thumbs'] as $key => $thumb) {
                                    if (strpos($thumb, '/' . $key . '/') === false) {
                                        // Old thumbnails
                                        $src[] = preg_replace('#\.[a-z]+$#i', '_thumb$0', $from);
                                        $dst[] = preg_replace('#\.[a-z]+$#i', '_thumb$0', $thumb);
                                    } else {
                                        // New thumbnails
                                        $src[] = str_replace('/' . $this->object->id . '/', '/0/', $thumb);
                                        $dst[] = str_replace('/0/', '/' . $this->object->id . '/', $thumb);
                                    }
                                }
                            } else {
                                $src[] = $tag;
                                $dst[] = '';
                            }
                            break;
                        }
                    }
                }
                if (!empty($src)) {
                    $text = str_replace($src, $dst, $text);
                    if ($text != $this->object->$field) {
                        $this->object->set($field, $text);
                        $update = true;
                    }
                }
            }
            if ($update) {
                $this->object->save();
            }
        }

        return $count;
    }

}

