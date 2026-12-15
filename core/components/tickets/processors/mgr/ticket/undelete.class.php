<?php

namespace Tickets\Processors\Mgr\Ticket;


class Undelete extends \MODX\Revolution\Processors\Resource\Undelete
{
    public $permission = 'ticket_delete';

}

