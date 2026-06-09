<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

require_login(true);
require_csrf();

$id = (int) request_value('id', 0);

if ($id <= 0) {
    json_response(['success' => false, 'message' => 'Domínio inválido.'], 422);
}

$stmt = db()->prepare('DELETE FROM domains WHERE id = ?');
$stmt->execute([$id]);
log_action('delete_domain', ['id' => $id]);

json_response([
    'success' => true,
    'message' => 'Domínio deletado.',
    'domains' => fetch_domains(),
]);
