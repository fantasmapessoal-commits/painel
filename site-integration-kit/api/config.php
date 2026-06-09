<?php

declare(strict_types=1);

function env_value(string $key, string $fallback = ''): string
{
    $value = getenv($key);

    return $value === false || trim($value) === '' ? $fallback : trim($value);
}

return [
    /*
     * URL do painel principal e Token servidor copiado no botão "Integração do site".
     * O token deve ficar apenas no backend PHP, nunca em JavaScript público.
     */
    'panel' => [
        'base_url' => rtrim(env_value('PANEL_BASE_URL', 'https://painelfantasma.site'), '/'),
        'server_token' => env_value('PANEL_SERVER_TOKEN', 'COLE_AQUI_O_TOKEN_SERVIDOR_DO_PAINEL'),
    ],

    /*
     * Identificação do site dentro das referências e rastreamento.
     * Use letras, números, hífen ou underline.
     */
    'site_key' => env_value('SITE_KEY', 'meu-site'),

    /*
     * Valor padrão em centavos. Pode ser sobrescrito pelo frontend enviando
     * amount_cents, value_cents, amount, value ou valor no JSON.
     */
    'amount_cents' => (int) env_value('SITE_DEFAULT_AMOUNT_CENTS', '1000'),
    'description' => env_value('SITE_PAYMENT_DESCRIPTION', 'Pagamento do site'),

    /*
     * Dados fallback para teste. Em produção, envie os dados reais do cliente
     * no POST para api/criar-pix.php.
     */
    'customer' => [
        'name' => env_value('PIX_CUSTOMER_NAME', 'Cliente Teste'),
        'email' => env_value('PIX_CUSTOMER_EMAIL', 'cliente@example.com'),
        'phone' => env_value('PIX_CUSTOMER_PHONE', '11999999999'),
        'document' => env_value('PIX_CUSTOMER_DOCUMENT', '05531510101'),
    ],
];
