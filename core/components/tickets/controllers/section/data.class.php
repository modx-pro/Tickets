<?php

// The derivative delegation flow loads the core controller first;
// guard for standalone loads (tests, direct includes).
if (!class_exists('ResourceDataManagerController', false)) {
    require_once dirname(__DIR__, 4) . '/../manager/controllers/default/resource/data.class.php';
}

class TicketsSectionDataManagerController extends ResourceDataManagerController {
}