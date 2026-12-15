<?php

namespace Tickets\Processors\Mgr\Subscribe;

class Unsubscribe extends \MODX\Revolution\Processors\Processor
{
    public $object;
    public $classKey = 'tickets\Model\TicketsSection';
    public $languageTopics = array('tickets');
    public $permission = 'section_unsubscribe';

    /**
     * @return bool
     */
    public function checkPermissions()
    {
        if (!$this->modx->hasPermission($this->permission)) {
            return false;
        }

        return true;
    }


    /**
     * @return bool
     */
    public function process()
    {
        $parents = $this->getProperty('parents');
        $section = $this->modx->getObject('tickets\Model\TicketsSection', $parents, false);
        if (!$section) {
            return $this->failure($this->modx->lexicon('ticket_err_nf'));
        }
        $properties = $section->get('properties');

        $arrUnsubscribe = $this->getProperty('ids');
        if (!empty($properties['subscribers'])) {
            $properties['subscribers'] =
            array_filter($properties['subscribers'], function($k) use($arrUnsubscribe,$parents){
                if ($unsub = in_array($k, $arrUnsubscribe))
                    $this->logManagerAction($k,$parents);
                return !$unsub;
            });
        }

        $section->set('properties', $properties);
        $section->save();

        return $this->success();
    }

    public function logManagerAction($k,$parents) {
        $this->modx->logManagerAction('unsubscribe',$this->classKey,"{$parents} user {$k}");
    }

}

