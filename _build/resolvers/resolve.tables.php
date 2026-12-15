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
            $modx->addPackage('Tickets\\Model', $modelPath, null);
            $manager = $modx->getManager();

            // Remove old tables (only when the legacy table exists;
            // on a fresh install prepare() of SHOW COLUMNS fails).
            try {
                $authorTable = $modx->getTableName('tickets\Model\TicketAuthor');
                $existsStmt = $modx->query("SHOW TABLES LIKE '{$authorTable}'");
                if ($existsStmt && $existsStmt->fetch()) {
                    $c = $modx->prepare("SHOW COLUMNS IN {$authorTable}");
                    if ($c && $c->execute()) {
                        while ($tmp = $c->fetch(PDO::FETCH_ASSOC)) {
                            if ($tmp['Field'] == 'votes' || $tmp['Field'] == 'stars') {
                                $manager->removeObjectContainer('tickets\Model\TicketAuthor');
                                $manager->removeObjectContainer('tickets\Model\TicketAuthorAction');
                                break;
                            }
                        }
                    }
                }
            } catch (Throwable $throwable) {
                $modx->log(\MODX\Revolution\modX::LOG_LEVEL_WARN, '[Tickets] Legacy TicketAuthor check skipped: ' . $throwable->getMessage());
            }

            // Create or update new
            $tables = array(
                'tickets\Model\TicketComment',
                'tickets\Model\TicketThread',
                'tickets\Model\TicketView',
                'tickets\Model\TicketStar',
                'tickets\Model\TicketQueue',
                'tickets\Model\TicketFile',
                'tickets\Model\TicketVote',
                'tickets\Model\TicketAuthor',
                'tickets\Model\TicketAuthorAction',
                'tickets\Model\TicketTotal',
            );

            foreach ($tables as $table) {
                $manager->createObjectContainer($table);
                $table_name = $modx->getTableName($table);

                // FIELDS
                $fields = array();
                $sql = $modx->query("SHOW FIELDS FROM {$table_name}");
                while ($row = $sql->fetch(PDO::FETCH_ASSOC)) {
                    if (strpos($row['Type'], 'int') === 0) {
                        $type = 'integer';
                    } else {
                        $type = preg_replace('#\(.*#', '', $row['Type']);
                    }
                    $fields[$row['Field']] = strtolower($type);
                }

                // Add or alter existing fields
                $map = $modx->getFieldMeta($table);
                foreach ($map as $key => $field) {
                    // Add new fields
                    if (!isset($fields[$key])) {
                        if ($manager->addField($table, $key)) {
                            $modx->log(modX::LOG_LEVEL_INFO, "Added field \"{$key}\" in the table \"{$table}\"");
                        }
                    } else {
                        $type = strtolower($field['dbtype']);
                        if (strpos($type, 'int') === 0) {
                            $type = 'integer';
                        }
                        // Modify existing fields
                        if ($type != $fields[$key]) {
                            if ($manager->alterField($table, $key)) {
                                $modx->log(modX::LOG_LEVEL_INFO, "Updated field \"{$key}\" of the table \"{$table}\"");
                            }
                        }
                    }
                }
                // Remove old fields
                foreach ($fields as $key => $field) {
                    if (!isset($map[$key])) {
                        if ($manager->removeField($table, $key)) {
                            $modx->log(modX::LOG_LEVEL_INFO, "Removed field \"{$key}\" of the table \"{$table}\"");
                        }
                    }
                }

                // INDEXES
                $indexes = array();
                $sql = $modx->query("SHOW INDEXES FROM {$table_name}");

                $indexRows = array();
                while ($row = $sql->fetch(PDO::FETCH_ASSOC)) {
                    $indexRows[$row['Key_name']][] = $row;
                }
                foreach ($indexRows as $name => $rows) {
                    // Ordered column list (Seq_in_index), matching the
                    // map declaration order below (#274 review).
                    usort($rows, function ($a, $b) {
                        return (int)$a['Seq_in_index'] - (int)$b['Seq_in_index'];
                    });
                    $indexes[$name] = implode(':', array_column($rows, 'Column_name'));
                }
                $map = $modx->getIndexMeta($table);

                // Remove old indexes
                foreach ($indexes as $key => $index) {
                    if (!isset($map[$key])) {
                        if ($manager->removeIndex($table, $key)) {
                            $modx->log(modX::LOG_LEVEL_INFO, "Removed index \"{$key}\" of the table \"{$table}\"");
                        }
                    }
                }
                // Add or alter existing
                foreach ($map as $key => $index) {
                    $index = implode(':', array_keys($index['columns']));
                    if (!isset($indexes[$key])) {
                        if ($manager->addIndex($table, $key)) {
                            $modx->log(modX::LOG_LEVEL_INFO, "Added index \"{$key}\" in the table \"{$table}\"");
                        }
                    } else {
                        if ($index != $indexes[$key]) {
                            if ($manager->removeIndex($table, $key) && $manager->addIndex($table, $key)) {
                                $modx->log(modX::LOG_LEVEL_INFO, "Updated index \"{$key}\" of the table \"{$table}\"");
                            }
                        }
                    }
                }
            }

            // MODX 3 registers the package namespace via the transport
            // namespace vehicle; addExtensionPackage() is MODX 2-only.
            break;

        case xPDOTransport::ACTION_UNINSTALL:
            if ($modx instanceof \MODX\Revolution\modX) {

                // Keep mgr usable: custom CRC classes are gone with the package
                $resourceTable = $modx->getTableName('MODX\Revolution\modResource');
                $modx->exec(
                    "UPDATE {$resourceTable} SET class_key = 'MODX\Revolution\modDocument' WHERE class_key IN ('tickets\Model\Ticket', 'tickets\Model\TicketsSection')"
                );

                $modx->addPackage('Tickets\\Model', $modelPath, null);
                $manager = $modx->getManager();
                foreach (array(
                    'tickets\Model\TicketComment',
                    'tickets\Model\TicketThread',
                    'tickets\Model\TicketView',
                    'tickets\Model\TicketStar',
                    'tickets\Model\TicketQueue',
                    'tickets\Model\TicketFile',
                    'tickets\Model\TicketVote',
                    'tickets\Model\TicketAuthor',
                    'tickets\Model\TicketAuthorAction',
                    'tickets\Model\TicketTotal',
                ) as $table) {
                    $manager->removeObjectContainer($table);
                }

                // Menu/chunks may survive when UPDATE_OBJECT was false at install time
                if ($menu = $modx->getObject('MODX\Revolution\modMenu', array('text' => 'tickets', 'namespace' => 'tickets'))) {
                    $menu->remove();
                }

                if ($category = $modx->getObject('MODX\Revolution\modCategory', array('category' => 'Tickets'))) {
                    $categoryId = $category->get('id');
                    foreach ($modx->getCollection('MODX\Revolution\modPlugin', array('category' => $categoryId, 'name' => 'Tickets')) as $object) {
                        $object->remove();
                    }
                    foreach ($modx->getCollection('MODX\Revolution\modSnippet', array('category' => $categoryId)) as $object) {
                        if (strpos($object->get('name'), 'tickets\Model\Ticket') === 0) {
                            $object->remove();
                        }
                    }
                    foreach ($modx->getCollection('MODX\Revolution\modChunk', array('category' => $categoryId)) as $object) {
                        if (strpos($object->get('name'), 'tpl.Tickets.') === 0) {
                            $object->remove();
                        }
                    }
                    $category->remove();
                }
            }
            break;
    }
}
return true;