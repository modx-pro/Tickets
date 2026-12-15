<?php

namespace Tickets\Processors\Mgr\Ticket;


class Unpublish extends \MODX\Revolution\Processors\Resource\Unpublish
{
    public $permission = 'ticket_publish';

}

