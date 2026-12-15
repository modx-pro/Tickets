<?php
namespace tickets\Model\mysql;

use xPDO\xPDO;

class Ticket extends \tickets\Model\Ticket
{

    public static $metaMap = array (
        'package' => 'tickets\\Model',
        'version' => '3.0',
        'extends' => 'MODX\\Revolution\\modResource',
        'tableMeta' => 
        array (
            'engine' => 'InnoDB',
        ),
        'fields' => 
        array (
            'class_key' => 'tickets\\Model\\Ticket',
        ),
        'fieldMeta' => 
        array (
            'class_key' => 
            array (
                'dbtype' => 'varchar',
                'precision' => '100',
                'phptype' => 'string',
                'null' => false,
                'default' => 'tickets\\Model\\Ticket',
            ),
        ),
        'composites' => 
        array (
            'Views' => 
            array (
                'class' => 'tickets\\Model\\TicketView',
                'local' => 'id',
                'foreign' => 'parent',
                'cardinality' => 'many',
                'owner' => 'local',
            ),
            'Votes' => 
            array (
                'class' => 'tickets\\Model\\TicketVote',
                'local' => 'id',
                'foreign' => 'id',
                'cardinality' => 'many',
                'owner' => 'local',
            ),
            'Stars' => 
            array (
                'class' => 'tickets\\Model\\TicketStar',
                'local' => 'id',
                'foreign' => 'id',
                'cardinality' => 'many',
                'owner' => 'local',
            ),
            'Files' => 
            array (
                'class' => 'tickets\\Model\\TicketFile',
                'local' => 'id',
                'foreign' => 'parent',
                'cardinality' => 'many',
                'owner' => 'local',
            ),
            'Total' => 
            array (
                'class' => 'tickets\\Model\\TicketTotal',
                'local' => 'id',
                'foreign' => 'id',
                'cardinality' => 'one',
                'owner' => 'local',
            ),
        ),
        'aggregates' => 
        array (
            'Section' => 
            array (
                'class' => 'tickets\\Model\\TicketsSection',
                'local' => 'parent',
                'foreign' => 'id',
                'cardinality' => 'one',
                'owner' => 'foreign',
            ),
            'Threads' => 
            array (
                'class' => 'tickets\\Model\\TicketThread',
                'local' => 'id',
                'foreign' => 'resource',
                'cardinality' => 'many',
                'owner' => 'local',
            ),
        ),
    );

}
