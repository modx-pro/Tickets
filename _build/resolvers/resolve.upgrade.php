<?php

/** @var xPDOTransport $transport */
/** @var array $options */
/** @var modX $modx */
if ($transport->xpdo) {
    $modx =& $transport->xpdo;
    switch ($options[xPDOTransport::PACKAGE_ACTION]) {
        case xPDOTransport::ACTION_INSTALL:
            break;

        case xPDOTransport::ACTION_UPGRADE:
            if (!empty($options['chunks']) && !empty($options['update_chunks'])) {
                foreach ($options['update_chunks'] as $v) {
                    if (!empty($options['chunks'][$v]) && $chunk = $modx->getObject('MODX\Revolution\modChunk', array('name' => $v))) {
                        $chunk->set('snippet', $options['chunks'][$v]);
                        $chunk->save();
                        $modx->log(modX::LOG_LEVEL_INFO, 'Updated chunk "<b>' . $v . '</b>"');
                    }
                }
            }

            // Data upgrade from 1.x (MODX 2 class names) to 2.0
            // (MODX 3 FQCNs): migrate stored class_key/class values
            // so legacy tickets/sections and vote/star/file rows
            // stay visible to tickets\\Model\\* queries. Table
            // names are unchanged between the lines.
            $prefix = $modx->getOption('table_prefix', null, 'modx_');
            $contentTable = $modx->getTableName('MODX\\Revolution\\modResource');
            $classKeyMap = array(
                'Ticket' => 'tickets\\Model\\Ticket',
                'TicketsSection' => 'tickets\\Model\\TicketsSection',
            );
            foreach ($classKeyMap as $legacy => $fqcn) {
                $modx->query(
                    "UPDATE {$contentTable} SET class_key = " . $modx->quote($fqcn)
                    . " WHERE class_key = " . $modx->quote($legacy)
                );
                $modx->log(modX::LOG_LEVEL_INFO, 'Migrated class_key ' . $legacy . ' to ' . $fqcn);
            }
            $classMap = array(
                'Ticket' => 'tickets\\Model\\Ticket',
                'TicketComment' => 'tickets\\Model\\TicketComment',
            );
            foreach (array('tickets_votes', 'tickets_stars', 'tickets_files') as $tableSuffix) {
                foreach ($classMap as $legacy => $fqcn) {
                    $modx->query(
                        "UPDATE {$prefix}{$tableSuffix} SET class = " . $modx->quote($fqcn)
                        . " WHERE class = " . $modx->quote($legacy)
                    );
                }
                $modx->log(modX::LOG_LEVEL_INFO, 'Migrated class values in ' . $tableSuffix);
            }
            break;

        case xPDOTransport::ACTION_UNINSTALL:
            break;
    }
}
return true;