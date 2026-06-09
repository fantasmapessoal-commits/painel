<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

require_login(true);
require_csrf();

$pdo = db();

$clear = (string) request_value('clear', '');

if ($clear === 'visits') {
    $pdo->exec('DELETE FROM visits');
    log_action('clear_visits');

    json_response([
        'success' => true,
        'message' => 'Visitas removidas.',
    ]);
}

if ($clear === 'pix') {
    $pdo->exec('DELETE FROM pix_events');
    log_action('clear_pix');

    json_response([
        'success' => true,
        'message' => 'Pix gerados removidos.',
    ]);
}

if ((string) request_value('all', '') === 'all') {
    $pdo->exec('DELETE FROM visits');
    $pdo->exec('DELETE FROM pix_events');
    log_action('clear_dashboard');

    json_response([
        'success' => true,
        'message' => 'Visitas e Pix gerados foram removidos.',
    ]);
}

$visitId = (int) request_value('idVisita', 0);
if ($visitId > 0) {
    $stmt = $pdo->prepare('DELETE FROM visits WHERE id = ?');
    $stmt->execute([$visitId]);
    log_action('delete_visit', ['id' => $visitId]);

    json_response(['success' => true, 'message' => 'Visita removida.']);
}

$checkoutId = (int) request_value('idCheckout', 0);
if ($checkoutId > 0) {
    $stmt = $pdo->prepare('DELETE FROM pix_events WHERE id = ?');
    $stmt->execute([$checkoutId]);
    log_action('delete_pix', ['id' => $checkoutId]);

    json_response(['success' => true, 'message' => 'Pix removido.']);
}

json_response(['success' => false, 'message' => 'Nada para deletar.'], 422);
