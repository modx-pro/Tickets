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
                    if (!empty($options['chunks'][$v]) && $chunk = $modx->getObject('modChunk', array('name' => $v))) {
                        $chunk->set('snippet', $options['chunks'][$v]);
                        $chunk->save();
                        $modx->log(modX::LOG_LEVEL_INFO, 'Updated chunk "<b>' . $v . '</b>"');
                    }
                }
            }

            /** @var modAction $action */
            if ($action = $modx->getObject('modAction', array('namespace' => 'tickets'))) {
                $action->remove();
                /** @var modMenu $menu */
                if ($menu = $modx->getObject('modMenu', array('text' => 'tickets'))) {
                    $menu->remove();
                }
                @unlink(MODX_ASSETS_PATH . 'components/tickets/css/mgr/font-awesome.min.css');
                @unlink(MODX_ASSETS_PATH . 'components/tickets/css/fonts/FontAwesome.otf');
                @unlink(MODX_ASSETS_PATH . 'components/tickets/css/fonts/fontawesome-webfont.eot');
                @unlink(MODX_ASSETS_PATH . 'components/tickets/css/fonts/fontawesome-webfont.svg');
                @unlink(MODX_ASSETS_PATH . 'components/tickets/css/fonts/fontawesome-webfont.ttf');
                @unlink(MODX_ASSETS_PATH . 'components/tickets/css/fonts/fontawesome-webfont.woff');
                @rmdir(MODX_ASSETS_PATH . 'components/tickets/css/fonts');
                @unlink(MODX_CORE_PATH . 'components/tickets/index.class.php');
                // Removed frontend libraries (#258): file vehicles copy
                // new assets but never delete removed ones on upgrade.
                foreach (array(
                    'js/web/lib/jquery.min.js',
                    'js/web/lib/jquery-1.10.2.min.map',
                    'js/web/lib/jquery.form.min.js',
                    'js/web/lib/jquery.jgrowl.min.js',
                    'js/web/lib/jquery.jgrowl.map',
                    'js/web/lib/jquery.sisyphus.min.js',
                    'js/web/lib/sortable/jquery.binding.js',
                    'js/web/lib/plupload/Moxie.swf',
                    'js/web/lib/plupload/Moxie.xap',
                    'js/web/editor/jquery.markitup.js',
                    'css/web/lib/jquery.jgrowl.min.css',
                ) as $removedAsset) {
                    @unlink(MODX_ASSETS_PATH . 'components/tickets/' . $removedAsset);
                }
            }
            break;

        case xPDOTransport::ACTION_UNINSTALL:
            break;
    }
}
return true;