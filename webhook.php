<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

require_login(true);

$domainId = domain_id_from_request(request_value('domain_id', 0));

json_response(array_merge(['success' => true], dashboard_payload($domainId)));
