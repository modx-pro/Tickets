<?php

$actionFields = array(
    array(
        'name' => 'tickets-box-publishing-information',
        'tab' => 'modx-resource-main-right',
        'fields' => array(
            'publishedon',
            'pub_date',
            'unpub_date',
            'template',
            'modx-resource-createdby',
            'tickets-combo-section',
            'alias',
        ),
    ),
    array(
        'name' => 'tickets-box-options',
        'tab' => 'modx-resource-main-right',
        'fields' => array(
            'searchable',
            'properties[disable_jevix]',
            'cacheable',
            'properties[process_tags]',
            'published',
            'private',
            'privateweb',
            'richtext',
            'hidemenu',
            'isfolder',
            'show_in_tree',
        ),
    ),
    array(
        'name' => 'modx-tickets-comments',
        'tab' => '',
        'fields' => array(),
    ),
    array(
        'name' => 'modx-tickets-subscribes',
        'tab' => '',
        'fields' => array(),
    ),
);

$resourceActions = array('resource/create', 'resource/update');

/** @var xPDOTransport $transport */
/** @var array $options */
/** @var modX $modx */
if ($transport->xpdo) {
    $modx =& $transport->xpdo;
    switch ($options[xPDOTransport::PACKAGE_ACTION]) {
        case xPDOTransport::ACTION_INSTALL:
        case xPDOTransport::ACTION_UPGRADE:
            /** @var modActionField $action */
            if ($modx->getCount('MODX\Revolution\modActionField', array('name' => 'publishedon', 'other' => 'tickets')) > 1) {
                $modx->removeCollection('MODX\Revolution\modActionField', array('other' => 'tickets'));
            }

            foreach ($resourceActions as $actionId) {
                $c = $modx->newQuery('MODX\Revolution\modActionField', array('type' => 'tab', 'action' => $actionId));
                $c->select('max(`rank`)');
                $tabIdx = 0;
                if ($c->prepare() && $c->stmt->execute()) {
                    $tabIdx = $c->stmt->fetchColumn();
                    $tabIdx += 1;
                }

                foreach ($actionFields as $tab) {
                    /** @var modActionField $tabObj */
                    if (!$tabObj = $modx->getObject('MODX\Revolution\modActionField',
                        array('action' => $actionId, 'name' => $tab['name'], 'other' => 'tickets'))
                    ) {
                        $tabObj = $modx->newObject('MODX\Revolution\modActionField');
                    }
                    $tabObj->fromArray(array_merge($tab, array(
                        'action' => $actionId,
                        'form' => 'modx-panel-resource',
                        'type' => 'tab',
                        'other' => 'tickets',
                        'rank' => $tabIdx,
                    )), '', true, true);
                    $success = $tabObj->save();
                    /*if ($success) {
                        $modx->log(\MODX\Revolution\modX::LOG_LEVEL_INFO,'[Tickets] Tab ' . $tab['name'] . ' added!');
                    } else {
                        $modx->log(\MODX\Revolution\modX::LOG_LEVEL_ERROR,'[Tickets] Could not add Tab ' . $tab['name'] . '!');
                    }*/

                    $tabIdx++;
                    $idx = 0;
                    foreach ($tab['fields'] as $field) {
                        if (!$fieldObj = $modx->getObject('MODX\Revolution\modActionField',
                            array('action' => $actionId, 'name' => $field, 'tab' => $tab['name'], 'other' => 'tickets'))
                        ) {
                            $fieldObj = $modx->newObject('MODX\Revolution\modActionField');
                        }
                        $fieldObj->fromArray(array(
                            'action' => $actionId,
                            'name' => $field,
                            'tab' => $tab['name'],
                            'form' => 'modx-panel-resource',
                            'type' => 'field',
                            'other' => 'tickets',
                            'rank' => $idx,
                        ), '', true, true);
                        $success = $fieldObj->save();
                        /*if ($success) {
                            $modx->log(\MODX\Revolution\modX::LOG_LEVEL_INFO,'[Tickets] Action field ' . $field . ' added!');
                        } else {
                            $modx->log(\MODX\Revolution\modX::LOG_LEVEL_ERROR,'[Tickets] Could not add Action Field ' . $field . '!');
                        }*/
                        $idx++;

                    }
                }
            }
            break;
        case xPDOTransport::ACTION_UNINSTALL:
            $modx->removeCollection('MODX\Revolution\modActionField', array('other' => 'tickets'));
            break;
    }
}

return true;
