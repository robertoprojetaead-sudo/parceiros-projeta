<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'sendgrid' => [
        'api_key' => env('SENDGRID_API_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'asaas' => [
        'api_key' => env('ASAAS_API_KEY'),
        'base_url' => env('ASAAS_BASE_URL', 'https://api-sandbox.asaas.com/v3'),
        // Prazo padrão de vencimento do boleto — ainda não definido pelo negócio (dossiê §13).
        'default_due_days' => env('ASAAS_DEFAULT_DUE_DAYS', 7),
        // Token estático enviado pelo Asaas no header `asaas-access-token` de
        // todo webhook — configurado também no painel ao cadastrar a URL
        // (dossiê §10: "validação de assinatura nos webhooks").
        'webhook_token' => env('ASAAS_WEBHOOK_TOKEN'),
        // Split fixo do repasse: wallet + percentual aplicados a toda cobrança
        // gerada. Parceiros não têm wallet própria (ver remoção de
        // Partner::wallet_id/split_percentage), então o repasse aponta sempre
        // para esta carteira única. O percentual é aplicado sobre o valor da
        // cobrança para virar um `fixedValue` (ver AsaasClient::split()) — o
        // parceiro recebe exatamente esse valor, sem desconto da taxa de
        // geração do boleto, exceto quando a margem da instituição não cobre
        // a taxa (ver `boleto_fee` abaixo).
        'split_wallet_id' => env('PARTNER_WALLET_ID'),
        'split_percentage' => env('PARTNER_SPLIT_PERCENTAGE'),
        // Taxa fixa cobrada pelo Asaas na emissão de um boleto (valor do
        // plano contratado, não vem na resposta da criação da cobrança). O
        // Asaas calcula o split sempre sobre o valor líquido (bruto − taxa) e
        // rejeita a cobrança se a soma dos `fixedValue` ultrapassar esse
        // líquido — usamos essa taxa para nunca pedir mais do que o líquido
        // vai ter (ver AsaasClient::split()).
        'boleto_fee' => env('ASAAS_BOLETO_VALUE', 1.99),
    ],

];
