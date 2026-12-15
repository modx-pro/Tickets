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

            // MODX 2 legacy cleanup (modAction lookup, mgr font-awesome
            // assets, index.class.php) is dropped on the MODX 3 line:
            // the modAction class no longer exists and 2.0 installs
            // fresh instead of upgrading 1.x rows in place (spike).
            break;

        case xPDOTransport::ACTION_UNINSTALL:
            break;
    }
}
return true;