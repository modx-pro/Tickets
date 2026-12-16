<?php
/**
 * Schema parity check between a released MODX 2 Tickets package
 * (1.15.x mysql maps) and the MODX 3 `tickets\Model` model:
 * fields, fieldMeta and indexes must match per class. The only
 * expected diff is the explicit `class_key` default field the
 * MODX 3 generator emits on Ticket/TicketsSection maps (the
 * column itself exists in both cores' site_content).
 *
 * Usage:
 *   php _build/ci-check-schema-parity.php <old-mysql-dir> [repo-root] [modx-vendor-autoload]
 *
 * <old-mysql-dir> points at the extracted release package's
 * model/tickets/mysql directory (with *.map.inc.php files).
 * Exits non-zero when unexpected diffs are found.
 */

error_reporting(E_ALL & ~E_DEPRECATED & ~E_WARNING);

$oldDir = $argv[1] ?? null;
if (!$oldDir || !is_dir($oldDir)) {
    fwrite(STDERR, "Usage: php ci-check-schema-parity.php <old-mysql-dir> [repo-root] [modx-vendor-autoload]\n");
    exit(2);
}
$repo = $argv[2] ?? dirname(__DIR__);
$autoload = $argv[3] ?? $repo . '/modx/core/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "MODX vendor autoload not found at {$autoload} (run the local stand once to create ./modx)\n");
    exit(2);
}
require $autoload;

foreach (glob($repo . '/core/components/tickets/model/tickets/Model/*.php') as $f) {
    require_once $f;
}
foreach (glob($repo . '/core/components/tickets/model/tickets/Model/mysql/*.php') as $f) {
    require_once $f;
}

$xpdo_meta_map = array();
foreach (glob($oldDir . '/*.map.inc.php') as $f) {
    include $f;
}

$classes = array(
    'Ticket', 'TicketsSection', 'TicketComment', 'TicketThread', 'TicketVote',
    'TicketStar', 'TicketFile', 'TicketView', 'TicketTotal', 'TicketAuthor',
    'TicketAuthorAction', 'TicketQueue',
);

// Expected-only diffs: FQCN class_key defaults added by the MODX 3 generator.
$expectedNewFields = array(
    'Ticket' => array('class_key'),
    'TicketsSection' => array('class_key'),
);

function normVal($v)
{
    if (is_array($v)) {
        $out = array();
        foreach ($v as $k => $val) {
            $out[$k] = normVal($val);
        }
        ksort($out);
        return $out;
    }
    return $v;
}

$diffs = 0;
foreach ($classes as $name) {
    $old = $xpdo_meta_map[$name] ?? null;
    if (!$old) {
        echo "$name: NO OLD MAP\n";
        $diffs++;
        continue;
    }
    $rc = new ReflectionClass('tickets\\Model\\mysql\\' . $name);
    $new = $rc->getStaticPropertyValue('metaMap');

    $of = $old['fields'] ?? array();
    $nf = $new['fields'] ?? array();
    foreach (array_diff_key($of, $nf) as $k => $v) {
        echo "$name field ONLY-OLD: $k = " . json_encode($v) . "\n";
        $diffs++;
    }
    foreach (array_diff_key($nf, $of) as $k => $v) {
        if (in_array($k, $expectedNewFields[$name] ?? array(), true)) {
            continue;
        }
        echo "$name field ONLY-NEW: $k = " . json_encode($v) . "\n";
        $diffs++;
    }
    foreach ($of as $k => $v) {
        if (array_key_exists($k, $nf) && normVal($v) != normVal($nf[$k])) {
            echo "$name field VALUE-DIFF: $k old=" . json_encode($v) . " new=" . json_encode($nf[$k]) . "\n";
            $diffs++;
        }
    }

    $om = $old['fieldMeta'] ?? array();
    $nm = $new['fieldMeta'] ?? array();
    foreach ($om as $k => $meta) {
        if (!isset($nm[$k])) {
            echo "$name fieldMeta ONLY-OLD: $k\n";
            $diffs++;
            continue;
        }
        foreach (array('dbtype', 'precision', 'phptype', 'null', 'default', 'attributes', 'index', 'generated') as $key) {
            $ov = $meta[$key] ?? null;
            $nv = $nm[$k][$key] ?? null;
            if ($ov != $nv) {
                echo "$name fieldMeta DIFF: $k.$key old=" . json_encode($ov) . " new=" . json_encode($nv) . "\n";
                $diffs++;
            }
        }
    }
    foreach (array_diff_key($nm, $om) as $k => $v) {
        if (in_array($k, $expectedNewFields[$name] ?? array(), true)) {
            continue;
        }
        echo "$name fieldMeta ONLY-NEW: $k\n";
        $diffs++;
    }

    $oi = $old['indexes'] ?? array();
    $ni = $new['indexes'] ?? array();
    foreach ($oi as $k => $idx) {
        if (!isset($ni[$k])) {
            echo "$name index ONLY-OLD: $k\n";
            $diffs++;
            continue;
        }
        $oc = array_keys($idx['columns'] ?? array());
        $nc = array_keys($ni[$k]['columns'] ?? array());
        if ($oc !== $nc
            || ($idx['primary'] ?? false) != ($ni[$k]['primary'] ?? false)
            || ($idx['unique'] ?? false) != ($ni[$k]['unique'] ?? false)
        ) {
            echo "$name index DIFF: $k\n";
            $diffs++;
        }
    }
    foreach (array_diff_key($ni, $oi) as $k => $v) {
        echo "$name index ONLY-NEW: $k\n";
        $diffs++;
    }
}

if ($diffs === 0) {
    echo "SCHEMA-PARITY-OK\n";
    exit(0);
}
echo "SCHEMA-DIFFS: $diffs\n";
exit(1);
