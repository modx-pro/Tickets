<?php
namespace tickets\Model;

use xPDO\xPDO;

/**
 * Class TicketAuthorAction
 *
 *
 * @package tickets\Model
 */
class TicketAuthorAction extends \xPDO\Om\xPDOObject
{


    /**
     * @param null $cacheFlag
     *
     * @return bool
     */
    public function save($cacheFlag = null)
    {
        $time = time();
        $this->set('createdon', $time);
        $this->set('year', date('Y', $time));
        $this->set('month', date('m', $time));
        $this->set('day', date('d', $time));

        return parent::save($cacheFlag);
    }
}
