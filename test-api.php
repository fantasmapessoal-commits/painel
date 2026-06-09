<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

require_login(true);

json_response(gateway_test_result());
