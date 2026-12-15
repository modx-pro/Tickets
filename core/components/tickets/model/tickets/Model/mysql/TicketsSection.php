<?php
namespace tickets\Model\mysql;

use xPDO\xPDO;

class TicketsSection extends \tickets\Model\TicketsSection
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
            'class_key' => 'tickets\\Model\\TicketsSection',
        ),
        'fieldMeta' => 
        array (
            'class_key' => 
            array (
                'dbtype' => 'varchar',
                'precision' => '100',
                'phptype' => 'string',
                'null' => false,
                'default' => 'tickets\\Model\\TicketsSection',
            ),
        ),
        'composites' => 
        array (
            'Tickets' => 
            array (
                'class' => 'tickets\\Model\\Ticket',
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
    );

}
