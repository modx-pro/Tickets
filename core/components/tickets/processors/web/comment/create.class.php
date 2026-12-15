<?php

namespace Tickets\Processors\Web\Comment;

class Create extends \MODX\Revolution\Processors\Model\CreateProcessor
{
    /** @var TicketComment $object */
    public $object;
    public $objectType = 'TicketComment';
    public $classKey = 'tickets\Model\TicketComment';
    public $languageTopics = array('tickets:default');
    public $permission = 'comment_save';
    public $beforeSaveEvent = 'OnBeforeCommentSave';
    public $afterSaveEvent = 'OnCommentSave';
    /** @var TicketThread $thread */
    private $thread;
    private $guest = false;


    /**
     * @return bool
     */
    public function checkPermissions()
    {
        // Guest mode is decided by the server-side Tickets config
        // (snippet properties of the initialized service), never by
        // a request property: an authenticated user can never bypass
        // the comment_save permission by sending allowGuest=1.
        $isGuestRequest = !$this->modx->user->isAuthenticated($this->modx->context->key);
        $this->guest = $isGuestRequest && $this->configAllowsGuest();
        $this->unsetProperty('allowGuest');
        $this->unsetProperty('allowGuestEdit');
        $this->unsetProperty('captcha');

        return !empty($this->permission) && !$this->guest
            ? $this->modx->hasPermission($this->permission)
            : true;
    }


    /**
     * Server-side Tickets configuration value: the already initialized
     * service config first (action.php/snippet flow), then the thread
     * properties persisted by the snippet on render. Request
     * properties are never consulted for these keys.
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
        $tid = $this->getProperty('thread');
        if (!$this->thread = $this->modx->getObject('tickets\Model\TicketThread',
            array('name' => $tid, 'deleted' => 0, 'closed' => 0))
        ) {
            return $this->modx->lexicon('ticket_err_wrong_thread');
        } elseif ($pid = $this->getProperty('parent')) {
            if (!$parent = $this->modx->getObject('tickets\Model\TicketComment',
                array('id' => $pid, 'published' => 1, 'deleted' => 0))
            ) {
                return $this->modx->lexicon('ticket_comment_err_parent');
            }
        }

        // Required fields from server-side config, never from the request
        $requiredFields = array_map('trim', explode(',', (string)$this->ticketsConfigValue('requiredFields', 'name,email')));
        foreach ($requiredFields as $field) {
            $value = $this->modx->stripTags(trim($this->getProperty($field)));
            if (empty($value)) {
                $this->addFieldError($field, $this->modx->lexicon('field_required'));
            } elseif ($field == 'email' && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                $this->setProperty('email', '');
                $this->addFieldError($field, $this->modx->lexicon('ticket_comment_err_email'));
            } else {
                if ($field == 'email') {
                    $value = strtolower($value);
                }
                $this->setProperty($field, $value);
            }
        }
        // Email is validated unconditionally when present, even if a
        // tampered requiredFields list tried to skip it above.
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

        // Comment values
        $date = date('Y-m-d H:i:s');
        $customDate = trim((string)$this->getProperty('date', ''));
        $this->unsetProperty('date');
        if ($customDate !== '') {
            // Import/mgr only: group name is spoofable on frontend
            $canSetDate = (bool)$this->modx->user->get('sudo')
                || $this->modx->user->hasSessionContext('mgr');
            if (!$canSetDate) {
                return $this->modx->lexicon('ticket_err_access_denied');
            }
            $dt = \DateTime::createFromFormat('Y-m-d H:i:s', $customDate);
            $errors = \DateTime::getLastErrors();
            $valid = $dt instanceof \DateTime
                && $dt->format('Y-m-d H:i:s') === $customDate
                && empty($errors['warning_count'])
                && empty($errors['error_count']);
            if (!$valid) {
                return $this->modx->lexicon('ticket_err_form');
            }
            $date = $customDate;
        }

        // Publication is decided solely by server-side autoPublish
        // config. The request value is never honored, and neither is
        // the comment_publish permission: it ships in the default
        // member policies, so consulting it here would let every
        // member bypass moderation. Moderators publish via the mgr
        // processors. Tickets::saveComment() computes the same value
        // from the same config, so the action.php flow is unchanged.
        $autoPublish = $this->guest
            ? !empty($this->ticketsConfigValue('autoPublishGuest'))
            : !empty($this->ticketsConfigValue('autoPublish'));
        $this->setProperty('published', (bool)$autoPublish);
        unset($this->properties['rating'], $this->properties['rating_plus'], $this->properties['rating_minus']);

        // Additional properties
        $properties = $this->getProperties();
        $add = array();
        $meta = $this->modx->getFieldMeta('tickets\Model\TicketComment');
        foreach ($properties as $k => $v) {
            if (!isset($meta[$k])) {
                $add[$k] = $this->modx->stripTags($v);
            }
        }
        if (!$this->getProperty('published')) {
            $add['was_published'] = false;
        }
        unset($properties['requiredFields'], $add['date']);
        $ip = $this->modx->request->getClientIp();
        $this->setProperties(array(
            'text' => $text,
            'thread' => $this->thread->id,
            'ip' => $ip['ip'],
            'createdon' => $date,
            'createdby' => $this->modx->user->isAuthenticated($this->modx->context->key)
                ? $this->modx->user->id
                : 0,
            'editedon' => '',
            'editedby' => 0,
            'deleted' => 0,
            'deletedon' => '',
            'deletedby' => 0,
            'properties' => $add,
        ));
        $this->unsetProperty('action');
        $this->unsetProperty('raw');

        return parent::beforeSet();
    }


    /**
     * @return bool|null|string
     */
    public function beforeSave()
    {
        /** @var Tickets $Tickets */
        $Tickets = $this->modx->getService('tickets', 'Tickets', $this->modx->getOption('tickets.core_path', null,
            $this->modx->getOption('core_path') . 'components/tickets/') . 'model/tickets/'
        );
        if (!($Tickets instanceof \Tickets\Tickets)) {
            $this->modx->log(\MODX\Revolution\modX::LOG_LEVEL_ERROR, '[Tickets] Could not load Tickets service in TicketCommentCreateProcessor.');
            return $this->modx->lexicon('tickets_err_unknown');
        }
        if (!$this->modx->getObject('MODX\Revolution\modSnippet', array('name' => 'Jevix'))) {
            $this->modx->log(\MODX\Revolution\modX::LOG_LEVEL_ERROR, '[Tickets] Could not load Jevix snippet in TicketCommentCreateProcessor.');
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

        /** @var TicketThread $thread */
        if ($thread = $this->object->getOne('Thread')) {
            /** @var Ticket $ticket */
            if ($ticket = $thread->getOne('Ticket')) {
                /** @var TicketsSection $section */
                if ($section = $ticket->getOne('Section')) {
                    $sectionProperties = $section->get('properties');
                    $ratings = is_array($sectionProperties) ? ($sectionProperties['ratings'] ?? null) : null;
                    if (isset($ratings['min_comment_create']) && $ratings['min_comment_create'] !== '') {
                        if ($profile = $this->modx->getObject('tickets\Model\TicketAuthor', $this->object->get('createdby'))) {
                            $min = (float)$ratings['min_comment_create'];
                            $rating = $profile->get('rating');
                            if ($rating < $min) {
                                return $this->modx->lexicon('ticket_err_rating_comment', array('rating' => $min));
                            }
                        }
                    }
                }
            }
        }

        return true;
    }


    /**
     * @return bool
     */
    public function afterSave()
    {
        if ($this->object->get('published')) {
            $this->thread->fromArray(array(
                'comment_last' => $this->object->get('id'),
                'comment_time' => $this->object->get('createdon'),
            ));
            $this->thread->save();
        }

        if ($this->guest) {
            if (!isset($_SESSION['TicketComments'])) {
                $_SESSION['TicketComments'] = array('ids' => array());
            }
            $_SESSION['TicketComments']['name'] = $this->object->get('name');
            $_SESSION['TicketComments']['email'] = $this->object->get('email');
            $_SESSION['TicketComments']['ids'][$this->object->get('id')] = 1;
        }

        $this->thread->updateCommentsCount();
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
        $q->andCondition(array('parent' => 0, 'createdby' => $this->modx->user->id), null, 1);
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
                $item->set('parent', $this->object->get('id'));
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
                                    $src[] = str_replace('/' . $this->object->id . '/', '/0/', $thumb);
                                    $dst[] = str_replace('/0/', '/' . $this->object->id . '/', $thumb);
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


