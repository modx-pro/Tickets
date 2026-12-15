<?php

$properties = array();

$tmp = array(
    'thread' => array(
        'name' => 'thread',
        'type' => 'textfield',
        'value' => '',
    ),
    'fastMode' => array(
        'type' => 'combo-boolean',
        'value' => true,
    ),/*
	'dateFormat' => array(
		'type' => 'textfield'
		'value' => 'd F Y H:i'
	),*/
    'gravatarIcon' => array(
        'type' => 'textfield',
        'value' => 'mm',
    ),
    'gravatarSize' => array(
        'type' => 'numberfield',
        'value' => '24',
    ),
    'gravatarUrl' => array(
        'type' => 'textfield',
        'value' => 'https://www.gravatar.com/avatar/',
    ),
    'tplCommentForm' => array(
        'type' => 'textfield',
        'value' => 'tpl.Tickets.comment.form',
    ),
    'tplCommentFormGuest' => array(
        'type' => 'textfield',
        'value' => 'tpl.Tickets.comment.form.guest',
    ),
    'tplCommentAuth' => array(
        'type' => 'textfield',
        'value' => 'tpl.Tickets.comment.one.auth',
    ),
    'tplCommentGuest' => array(
        'type' => 'textfield',
        'value' => 'tpl.Tickets.comment.one.guest',
    ),
    'tplCommentDeleted' => array(
        'type' => 'textfield',
        'value' => 'tpl.Tickets.comment.one.deleted',
    ),
    'tplComments' => array(
        'type' => 'textfield',
        'value' => 'tpl.Tickets.comment.wrapper',
    ),
    'tplLoginToComment' => array(
        'type' => 'textfield',
        'value' => 'tpl.Tickets.comment.login',
    ),
    'tplCommentEmailOwner' => array(
        'type' => 'textfield',
        'value' => 'tpl.Tickets.comment.email.owner',
    ),
    'tplCommentEmailReply' => array(
        'type' => 'textfield',
        'value' => 'tpl.Tickets.comment.email.reply',
    ),
    'tplCommentEmailSubscription' => array(
        'type' => 'textfield',
        'value' => 'tpl.Tickets.comment.email.subscription',
    ),
    'tplCommentEmailBcc' => array(
        'type' => 'textfield',
        'value' => 'tpl.Tickets.comment.email.bcc',
    ),
    'tplCommentEmailUnpublished' => array(
        'type' => 'textfield',
        'value' => 'tpl.Tickets.comment.email.unpublished',
    ),
    'autoPublish' => array(
        'type' => 'combo-boolean',
        'value' => true,
    ),
    'autoPublishGuest' => array(
        'type' => 'combo-boolean',
        'value' => true,
    ),
    'formBefore' => array(
        'type' => 'combo-boolean',
        'value' => false,
    ),
    'depth' => array(
        'type' => 'numberfield',
        'desc' => 'tickets_prop_commentsDepth',
        'value' => 0,
    ),
    'tree' => array(
        'type' => 'combo-boolean',
        'value' => true,
    ),
    'allowGuest' => array(
        'type' => 'combo-boolean',
        'value' => false,
    ),
    'allowGuestEdit' => array(
        'type' => 'combo-boolean',
        'value' => true,
    ),
    'allowGuestEmails' => array(
        'type' => 'combo-boolean',
        'value' => false,
    ),
    'enableCaptcha' => array(
        'type' => 'combo-boolean',
        'value' => true,
    ),
    'minCaptcha' => array(
        'type' => 'numberfield',
        'value' => 1,
    ),
    'maxCaptcha' => array(
        'type' => 'numberfield',
        'value' => 10,
    ),
    'requiredFields' => array(
        'type' => 'textfield',
        'value' => 'name,email',
    ),
    'threadUrl' => array(
        'type' => 'textfield',
        'value' => '',
    ),
    'sortby' => array(
        'type' => 'textfield',
        'value' => 'TicketComment.id',
    ),
    'sortdir' => array(
        'type' => 'list',
        'options' => array(
            array('text' => 'ASC', 'value' => 'ASC'),
            array('text' => 'DESC', 'value' => 'DESC'),
        ),
        'value' => 'ASC',
    ),
    'limit' => array(
        'type' => 'numberfield',
        'value' => 0,
    ),
    'maxComments' => array(
        'type' => 'numberfield',
        'value' => 0,
    ),
    'offset' => array(
        'type' => 'numberfield',
        'value' => 0,
    ),
    'outputSeparator' => array(
        'type' => 'textfield',
        'value' => "\n",
    ),
    'toPlaceholder' => array(
        'type' => 'textfield',
        'value' => '',
    ),
    'separatePlaceholder' => array(
        'type' => 'combo-boolean',
        'value' => false,
    ),
    'showLog' => array(
        'type' => 'combo-boolean',
        'value' => false,
    ),
    'showUnpublished' => array(
        'type' => 'combo-boolean',
        'value' => false,
    ),
    'where' => array(
        'type' => 'textfield',
        'value' => '',
    ),
    'allowFiles' => array(
        'type' => 'combo-boolean',
        'value' => false,
    ),
    'source' => array(
        'type' => 'numberfield',
        'value' => 0,
    ),
    'tplFiles' => array(
        'type' => 'textfield',
        'value' => 'tpl.Tickets.comment.form.files',
    ),
    'tplFile' => array(
        'type' => 'textfield',
        'value' => 'tpl.Tickets.form.file',
    ),
    'tplImage' => array(
        'type' => 'textfield',
        'value' => 'tpl.Tickets.form.image',
    ),
);

foreach ($tmp as $k => $v) {
    $properties[$k] = array_merge(array(
        'name' => $k,
        'desc' => 'tickets_prop_' . $k,
        'lexicon' => 'tickets:properties',
    ), $v);
}

return $properties;
