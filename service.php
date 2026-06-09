<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['success' => false, 'message' => 'Metodo nao permitido.'], 405);
}

$usuario = trim((string) request_value('usuario', ''));
$senha = (string) request_value('senha', '');

if ($usuario === '' || $senha === '') {
    json_response(['success' => false, 'message' => 'Preencha todos os campos.'], 422);
}

$stmt = db()->prepare('SELECT id, username, password_hash FROM users WHERE username = ? LIMIT 1');
$stmt->execute([$usuario]);
$user = $stmt->fetch();

if (!$user || !password_verify($senha, $user['password_hash'])) {
    log_action('login_failed', ['username' => $usuario]);
    json_response(['success' => false, 'message' => 'Usuario ou senha invalidos.'], 401);
}

session_regenerate_id(true);
$_SESSION['user_id'] = (int) $user['id'];
$_SESSION['username'] = $user['username'];
csrf_token();

log_action('login_success', ['username' => $user['username']]);

json_response([
    'success' => true,
    'message' => 'Login realizado com sucesso.',
]);
