# Painel Telas 2026

Primeira base funcional em PHP com SQLite, login, dashboard, métricas em tempo real, domínios, bloqueio de IP, configuração de gateway/chave Pix e endpoints para visitas/Pix.

## Acesso inicial

- Login: `admin`
- Senha: `admin123`

Você pode trocar antes do primeiro acesso usando variáveis de ambiente:

```bash
PANEL_ADMIN_USER=seu_login PANEL_ADMIN_PASSWORD=sua_senha php -S localhost:8000
```

## Rodar local

Requisito do banco local:

```bash
sudo apt install php8.3-sqlite3
```

Depois de instalar, confira se apareceu `pdo_sqlite` ou `sqlite3`:

```bash
php -m | grep -i sqlite
```

Se o servidor PHP já estiver rodando, pare e inicie novamente.

```bash
php -S localhost:8000
```

Abra `http://localhost:8000`.

## Arquivos principais

- `index.php`: login
- `service.php`: autenticação
- `dashboard.php`: painel administrativo
- `webhook.php`: dados em tempo real
- `update_dns.php`, `delete_dns.php`: domínios
- `changeGateway.php`, `update_key.php`, `test-api.php`: gateway/chave Pix
- `block.php`, `unblock.php`: bloqueio de IPs
- `delete.php`: apagar visitas/Pix
- `collector.js.php` e `collect.php`: script de visitas para sites próprios
- `test-payment.php`: cobrança de teste pela gateway selecionada no painel
- `create-payment.php`: criação de pagamento/Pix por integração externa com token
- `pix-webhook.php`: registro de Pix por integração externa com token e IPN ParadisePag

Use o script copiado em "Integração do site" somente em sites que você administra e onde exista consentimento/aviso adequado para coleta de métricas.

O dashboard possui filtro por domínio para separar visitas, Pix, faturamento, pessoas online e conversões de cada site.

## ParadisePag

A documentação correta é `https://multi.paradisepags.com/documentation`.
O painel usa somente a Secret Key da ParadisePag no cabeçalho `X-API-Key`.

Fluxo integrado:

- teste de API: `GET https://multi.paradisepags.com/api/v1/seller.php`
- criação de Pix: `POST https://multi.paradisepags.com/api/v1/transaction.php`
- webhook: `POST /pix-webhook.php` recebendo `transaction_id`, `external_id`, `status`, `amount`, `customer` e `pix_code`

Para gerar Pix via integração externa, chame `create-payment.php` com o cabeçalho `X-Panel-Token` usando o `collector_secret` do painel. Envie `amount` em centavos ou `value_cents`, além de `customer.name`, `customer.email`, `customer.document` e `customer.phone`.
Envie também `site_domain` ou `page` para o painel vincular o Pix ao domínio correto.

## Integração dos sites

Fluxo da versão 1.0:

1. O painel fica instalado em `painelfantasma.site`.
2. Cada site recebe a integração uma vez no backend/frontend.
3. A ParadisePag fica configurada somente no painel.
4. Depois disso, para ativar um novo site, cadastre o domínio no painel e configure o Token servidor no backend desse site.

Nesta versão não é necessário TXT no DNS, CNAME ou subdomínio. Esse modelo pode ficar para uma versão 2.0.

No dashboard, use o botão `Integração do site` para copiar:

- o script universal de visitas;
- o endpoint `create-payment.php`;
- o token servidor;
- um exemplo PHP para gerar cobrança Pix sem expor o token no JavaScript público.

O token servidor deve ficar somente no backend do site. Não coloque `X-Panel-Token` em JavaScript público.
