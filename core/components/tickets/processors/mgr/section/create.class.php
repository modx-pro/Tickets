<?php

namespace Tickets\Processors\Mgr\Section;


class Create extends \MODX\Revolution\Processors\Resource\Create
{
    /** @var TicketsSection $object */
    public $object;
    public $classKey = 'tickets\Model\TicketsSection';

    /**
     * MODX 3 resolves derivative resource processors by class_key
     * ({ClassKey}CreateProcessor in the model namespace); pin the
     * instance to this processor class instead.
     */
    public static function getInstance(\MODX\Revolution\modX $modx, $className, $properties = []): \MODX\Revolution\Processors\Model\CreateProcessor
    {
        return new static($modx, $properties);
    }



    /**
     * MODX 3 Resource\Create builds the object from the class_key
     * request property (default modDocument); pin ours so mgr
     * forms that omit it still create a TicketsSection.
     *
     * @return bool|string
     */
    public function initialize()
    {
        $this->setDefaultProperties(array('class_key' => 'tickets\\Model\\TicketsSection'));

        return parent::initialize();
    }


    /**
     * @return array|string
     */
    public function beforeSet()
    {
        $this->setProperties(array(
            'isfolder' => 1,
        ));

        return parent::beforeSet();
    }


    /**
     * @return string
     */
    public function prepareAlias()
    {
        if ($this->workingContext->getOption('tickets.section_id_as_alias')) {
            $alias = 'empty';
            $this->setProperty('alias', $alias);
        } else {
            $alias = parent::prepareAlias();
        }

        return $alias;
    }


    /**
     * @return mixed
     */
    public function afterSave()
    {
        if ($this->object->alias == 'empty') {
            $this->object->set('alias', $this->object->id);
            $this->object->save();
        }

        // Updating resourceMap before OnDocSaveForm event
        $results = $this->modx->cacheManager->generateContext($this->object->context_key);
        if (isset($results['resourceMap'])) {
            $this->modx->context->resourceMap = $results['resourceMap'];
        }
        if (isset($results['aliasMap'])) {
            $this->modx->context->aliasMap = $results['aliasMap'];
        }
        $this->handleProperties();

        return parent::afterSave();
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
        $this->setProperty('properties', $properties);
    }
}