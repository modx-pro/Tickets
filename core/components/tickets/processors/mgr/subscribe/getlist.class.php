<?php

namespace Tickets\Processors\Mgr\Subscribe;

class GetList extends \MODX\Revolution\Processors\Model\GetListProcessor
{
    public $objectType = 'modUser';
    public $classKey = 'MODX\Revolution\modUser';
    public $permission = 'section_unsubscribe';
    public $languageTopics = array('tickets:default');
    public $defaultSortField = 'modUser.id';
    public $defaultSortDirection = 'DESC';
    public $subscribers = array();

    public function beforeQuery() {
        $target = intval($this->getProperty('parents'));
        if ($section = $this->modx->getObject('tickets\Model\TicketsSection', $target, false)) {
            $properties = $section->get('properties');
        }

        $this->subscribers = !empty($properties['subscribers'])
        ? $properties['subscribers']
        : array();
        return true;
    }

    public function prepareQueryBeforeCount(\xPDO\Om\xPDOQuery $c) {
        $c->leftJoin('MODX\Revolution\modUserProfile','Profile');
        if (empty($this->subscribers)) {
            $c->where(array(
                'modUser.id' => 0
            ));
        } else {
            $where = array(
                array('modUser.id:IN' => $this->subscribers)
            );
            
            if ($query = $this->getProperty('query', null)) {
                $query = trim($query);
                if (is_numeric($query)) {
                    $where[]['modUser.id:='] = $query;
                } else {
                    $where[] =  [
                        'Profile.fullname:LIKE' => '%' . $query . '%',
                        'OR:modUser.username:LIKE' => '%' . $query . '%',
                        'OR:Profile.email:LIKE' => '%' . $query . '%',
                    ];
                }
            }
            $c->where($where);
        }
        return $c;
    }

    public function prepareQueryAfterCount(\xPDO\Om\xPDOQuery $c) {
        $c->select($this->modx->getSelectColumns('MODX\Revolution\modUser','modUser'));
        $c->select($this->modx->getSelectColumns('MODX\Revolution\modUserProfile','Profile','',array('fullname','email')));

        return $c;
    }

    /**
     * Get the data of the query
     * @return array
     */
    public function getData() {
        $data = array();


        $limit = intval($this->getProperty('limit'));
        $start = intval($this->getProperty('start'));

        /* query for chunks */
        $c = $this->modx->newQuery($this->classKey);
        $c = $this->prepareQueryBeforeCount($c);
        $data['total'] = $this->modx->getCount($this->classKey,$c);
        $c = $this->prepareQueryAfterCount($c);

        $sortClassKey = $this->getSortClassKey();
        // Alias must be the short name, not the FQCN classKey.
        $sortKey = $this->modx->getSelectColumns($sortClassKey,$this->getProperty('sortAlias','modUser'),'',array($this->getProperty('sort')));
        if (empty($sortKey)) $sortKey = $this->getProperty('sort');
        $c->sortby($sortKey,$this->getProperty('dir'));
        if ($limit > 0) {
            $c->limit($limit,$start);
        }

        $data['results'] = $this->modx->getCollection($this->classKey,$c);
        return $data;
    }

    /**
     * @param xPDOObject $object
     *
     * @return array
     */
    public function prepareRow(\xPDO\Om\xPDOObject $object)
    {
        $array = parent::prepareRow($object);

        unset($array['properties']);

        $array['actions'] = array();
        $array['actions'][] = array(
            'cls' => '',
            'icon' => 'icon icon-trash-o action-gray',
            'title' => $this->modx->lexicon('tickets_action_unsubscribe'),
            'multiple' => $this->modx->lexicon('tickets_action_unsubscribe'),
            'action' => 'unsubscribeSection',
            'button' => true,
            'menu' => false,
        );

        return $array;
    }
}

