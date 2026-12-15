<?php
/** @var array $scriptProperties */
// Accept the legacy short names and FQCNs; queries use the
// FQCN (TicketStar.class column), where/delegate use the alias.
$classAliases = array(
    'Ticket' => 'Ticket',
    'tickets\Model\Ticket' => 'Ticket',
    'TicketComment' => 'TicketComment',
    'tickets\Model\TicketComment' => 'TicketComment',
);
if (empty($class) || !isset($classAliases[$class])) {
    $class = 'Ticket';
}
$classAlias = $classAliases[$class];
$classFqcn = 'tickets\\Model\\' . $classAlias;
/** @var integer $user */
if (empty($user)) {
    $user = $modx->user->get('id');
}
unset($scriptProperties['user']);

$ids = array();
$q = $modx->newQuery('tickets\Model\TicketStar', array('class' => $classFqcn, 'createdby' => $user));
$q->select('id');
// No LIMIT here: pagination/sort belong to the delegated
// getTickets/getComments call below (#253 review).

$tstart = microtime(true);
if ($q->prepare() && $q->stmt->execute()) {
    $modx->queryTime = microtime(true) - $tstart;
    $modx->executedQueries++;

    $ids = $q->stmt->fetchAll(PDO::FETCH_COLUMN);
}

if (empty($ids)) {
    return false;
}

$where = array($classAlias . '.id:IN' => $ids);
foreach (array('where') as $v) {
    if (!empty($scriptProperties[$v])) {
        $tmp = $scriptProperties[$v];
        if (!is_array($tmp)) {
            $tmp = json_decode($tmp, true);
        }
        if (is_array($tmp)) {
            $$v = array_merge($$v, $tmp);
        }
    }
    unset($scriptProperties[$v]);
}
$scriptProperties['where'] = json_encode($where);
if (empty($parents)) {
    $scriptProperties['parents'] = 0;
}
if (empty($tpl)) {
    unset($scriptProperties['tpl']);
}
// The delegated snippet merges scriptProperties over its pdoFetch
// defaults, so a legacy short 'class' would override its FQCN
// class with a nonexistent global name on MODX 3.
$scriptProperties['class'] = $classFqcn;

return $classAlias == 'Ticket'
    ? $modx->runSnippet('getTickets', $scriptProperties)
    : $modx->runSnippet('getComments', $scriptProperties);