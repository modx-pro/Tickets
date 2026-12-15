<?php

/** @var xPDOTransport $transport */
/** @var array $options */
/** @var modX $modx */
if ($transport->xpdo) {
    $modx =& $transport->xpdo;
    $modelPath = MODX_CORE_PATH . 'components/tickets/model/';

    switch ($options[xPDOTransport::PACKAGE_ACTION]) {
        case xPDOTransport::ACTION_INSTALL:
        case xPDOTransport::ACTION_UPGRADE:
            $modx->addPackage('tickets\\Model', $modelPath, null);

            // Update comments count
            $threads = $modx->getIterator('tickets\Model\TicketThread', array('comments' => 0));
            /** @var TicketThread $thread */
            foreach ($threads as $thread) {
                $thread->updateCommentsCount();
            }

            // Update owners of votes entries
            $tmp = array();
            $q = $modx->newQuery('tickets\Model\TicketVote', array('owner' => 0));
            $q->select('class,id');
            if ($q->prepare() && $q->stmt->execute()) {
                while ($row = $q->stmt->fetch(PDO::FETCH_ASSOC)) {
                    if (empty($tmp[$row['class']])) {
                        $tmp[$row['class']] = array($row['id']);
                    } else {
                        $tmp[$row['class']][] = $row['id'];
                    }
                }
                if (!empty($tmp)) {
                    foreach ($tmp as $k => $v) {
                        $q = $modx->newQuery($k, array('id:IN' => $v));
                        $q->select('id,createdby');

                        $table = $modx->getTableName('tickets\Model\TicketVote');
                        $sql = "";
                        if ($q->prepare() && $q->stmt->execute()) {
                            while ($row = $q->stmt->fetch(PDO::FETCH_ASSOC)) {
                                $sql .= "UPDATE {$table} SET `owner` = {$row['createdby']} WHERE `id` = {$row['id']} AND `class` = '{$k}';\n";
                            }
                        }
                        $modx->exec($sql);
                    }

                }
            }
            break;

        case xPDOTransport::ACTION_UNINSTALL:
            break;
    }
}
return true;