# Kit de Integração de Sites

Este kit conecta qualquer site autorizado ao painel `https://painelfantasma.site`.

## Arquivos

- `api/config.php`: configura URL do painel, Token servidor, valor padrão e dados fallback.
- `api/criar-pix.php`: endpoint backend do site para gerar Pix pelo painel.
- `api/painel-tracker.php`: carrega o coletor universal de visitas do painel.
- `examples/frontend-fetch.js`: exemplo de chamada JavaScript.
- `examples/checkout-snippet.html`: exemplo mínimo de formulário Pix.

## Instalação

1. Copie a pasta `api/` para a raiz do site.
2. No painel, clique em `Integração do site` e copie o `Token servidor`.
3. Edite `api/config.php` no site:

```php
'server_token' => env_value('PANEL_SERVER_TOKEN', 'COLE_AQUI_O_TOKEN_SERVIDOR_DO_PAINEL'),
```

Troque `COLE_AQUI_O_TOKEN_SERVIDOR_DO_PAINEL` pelo token real.

4. Ajuste `site_key`, `amount_cents`, `description` e dados fallback do cliente.
5. Cadastre o domínio do site no painel em `add domínio`.
6. Cole este script antes de `</body>` nas páginas que devem contar visitas:

```html
<script defer src="/api/painel-tracker.php"></script>
```

## Gerar Pix

O frontend do site deve chamar:

```text
POST /api/criar-pix.php
Content-Type: application/json
```

Exemplo de body:

```json
{
  "amount_cents": 1990,
  "description": "Produto do site",
  "code": "produto-principal",
  "customer": {
    "name": "Cliente Teste",
    "email": "cliente@example.com",
    "phone": "11999999999",
    "document": "05531510101"
  }
}
```

Resposta esperada:

```json
{
  "success": true,
  "pix_code": "000201...",
  "qr_code_base64": "",
  "qr_code_url": "https://api.qrserver.com/..."
}
```

Use `qr_code_base64` se existir. Se não existir, use `qr_code_url`.

O kit envia `site_domain` e `page` automaticamente para o painel. Assim o dashboard consegue filtrar visitas e Pix por domínio.

## Segurança

- Nunca coloque o Token servidor em JavaScript público.
- O frontend chama apenas `/api/criar-pix.php`.
- A ParadisePag fica configurada somente no painel.
- O webhook da ParadisePag deve apontar para `https://painelfantasma.site/pix-webhook.php`.
