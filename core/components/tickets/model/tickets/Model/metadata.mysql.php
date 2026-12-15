<?php
$xpdo_meta_map = array (
    'version' => '3.0',
    'namespace' => 'tickets\\Model',
    'namespacePrefix' => '',
    'class_map' => 
    array (
        'MODX\\Revolution\\modResource' => 
        array (
            0 => 'tickets\\Model\\TicketsSection',
            1 => 'tickets\\Model\\Ticket',
        ),
        'xPDO\\Om\\xPDOSimpleObject' => 
        array (
            0 => 'tickets\\Model\\TicketComment',
            1 => 'tickets\\Model\\TicketThread',
            2 => 'tickets\\Model\\TicketQueue',
            3 => 'tickets\\Model\\TicketFile',
        ),
        'xPDO\\Om\\xPDOObject' => 
        array (
            0 => 'tickets\\Model\\TicketVote',
            1 => 'tickets\\Model\\TicketStar',
            2 => 'tickets\\Model\\TicketView',
            3 => 'tickets\\Model\\TicketAuthor',
            4 => 'tickets\\Model\\TicketAuthorAction',
            5 => 'tickets\\Model\\TicketTotal',
        ),
    ),
);