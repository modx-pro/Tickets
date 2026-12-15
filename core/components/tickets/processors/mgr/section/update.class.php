<?php

namespace Tickets\Processors\Mgr\Section;


class Update extends \MODX\Revolution\Processors\Resource\Update
{
    /** @var TicketsSection $object */
    public $object;
    public $classKey = 'tickets\Model\TicketsSection';

    /**
     * MODX 3 resolves derivative resource processors by class_key
     * ({ClassKey}UpdateProcessor in the model namespace); pin the
     * instance to this processor class instead.
     */
    public static function getInstance(\MODX\Revolution\modX $modx, $className, $properties = [])
    {
        return new static($modx, $properties);
    }



    /**
     * @return bool|null|string
     */
    public function initialize()
    {
        $primaryKey = $this->getProperty($this->primaryKeyField, false);
        if (empty($primaryKey)) {
            return $this->modx->lexicon($this->objectType . '_err_ns');
        }

        if (!$this->modx->getCount($this->classKey, array(
                'id' => $primaryKey,
                'class_key' => $this->classKey,
            )) && $res = $this->modx->getObject('MODX\Revolution\modResource', array('id' => $primaryKey))
        ) {
            $res->set('class_key', $this->classKey);
            $res->save();
        }

        return parent::initialize();
    }


    /**
     * @return int|mixed|string
     */
    public function checkFriendlyAlias()
    {
        if ($this->workingContext->getOption('tickets.section_id_as_alias')) {
            $alias = $this->object->id;
            $this->setProperty('alias', $alias);
        } else {
            $alias = parent::checkFriendlyAlias();
        }

        return $alias;
    }


    /**
     * @return bool|string
     */
    public function beforeSet()
    {
        $this->setProperties(array(
            'isfolder' => 1,
            'hide_children_in_tree' => 0,
        ));

        $this->handleProperties();

        return parent::beforeSet();
    }


    /**
     * Handle boolean properties
     */
    public function handleProperties()
    {
        $properties = $this->getProperty('properties');
        if (!empty($properties['tickets'])) {
            foreach ($properties['tickets'] as &$property) {
                if ($property == 'true') {
                    $property = true;
                } elseif ($property == 'false') {
                    $property = false;
                }
            }
        }
        //pass array subscribers from previous state
        $old_properties = $this->object->get('properties');
        if (!empty($old_properties['subscribers'])) {
            $properties['subscribers'] = $old_properties['subscribers'];
        }
        $properties['syncsite'] = $this->getProperty('syncsite');
        $properties = array_merge($this->object->getProperties(), $properties);
        $this->setProperty('properties', $properties);
    }

}
