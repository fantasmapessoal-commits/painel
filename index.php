<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

if (is_logged_in()) {
    header('Location: dashboard.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="assets/app.css">
</head>
<body class="login-page">
    <main class="login-wrap">
        <section class="login-card">
            <div class="login-heading">
                <div class="login-logo-frame">
                    <img class="login-logo" src="assets/logo.png" alt="Logo">
                </div>
                <h1>Telas <span>2026</span></h1>
                <p>Acesse sua conta</p>
            </div>

            <form id="loginForm" class="login-form">
                <label>
                    Login
                    <input id="usuario" name="usuario" type="text" placeholder="Digite seu login" autocomplete="username" required>
                </label>

                <label>
                    Senha
                    <input id="senha" name="senha" type="password" placeholder="Digite sua senha" autocomplete="current-password" required>
                </label>

                <p id="msg" class="form-message" hidden></p>

                <button type="submit" id="loginBtn" class="primary-btn">Entrar</button>
            </form>

            <div class="support-line">
                Problemas para acessar?
                <a href="https://t.me/SEU_USUARIO" target="_blank" rel="noopener">Fale com o suporte</a>
            </div>
        </section>

        <p class="copyright">Todos os direitos reservados</p>
    </main>

    <script>
    const form = document.getElementById('loginForm');
    const msg = document.getElementById('msg');
    const btn = document.getElementById('loginBtn');

    function showMessage(text, type) {
        msg.textContent = text;
        msg.className = 'form-message ' + type;
        msg.hidden = false;
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        msg.hidden = true;

        const usuario = document.getElementById('usuario').value.trim();
        const senha = document.getElementById('senha').value;

        if (!usuario || !senha) {
            showMessage('Preencha todos os campos.', 'error');
            return;
        }

        btn.disabled = true;
        btn.textContent = 'Entrando...';

        try {
            const response = await fetch('service.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({usuario, senha})
            });
            const data = await response.json();

            if (data.success) {
                showMessage('Login realizado com sucesso.', 'success');
                window.setTimeout(() => window.location.href = 'dashboard.php', 500);
            } else {
                showMessage(data.message || 'Usuario ou senha invalidos.', 'error');
            }
        } catch (error) {
            showMessage('Erro ao conectar com o servidor.', 'error');
        } finally {
            btn.disabled = false;
            btn.textContent = 'Entrar';
        }
    });
    </script>
</body>
</html>
