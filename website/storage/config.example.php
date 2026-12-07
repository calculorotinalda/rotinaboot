<?php
/**
 * ROTINABOOT ULTIMATE — Ficheiro de Configuração Privada (EXEMPLO)
 * Guardar FORA da pasta pública (ex.: /home/calculorotina/rotinaboot-storage/config.php)
 */

return [
    'app_url'            => 'https://rotinaboot.calculorotina.com',
    'company_name'       => 'Calculorotina Unip. Lda.',
    'contact_email'      => 'pedro@calculorotina.com',
    'contact_phone'      => '+351 914 716 750',

    // Base de dados MariaDB / MySQL (se correr dentro de WordPress, herda automaticamente DB_* se omitido)
    'db' => [
        'host'    => 'localhost',
        'port'    => 3306,
        'name'    => 'rotinaboot_db',
        'user'    => 'rotinaboot_user',
        'pass'    => 'ALTERAR_PASSWORD_DB',
        'charset' => 'utf8mb4',
    ],

    // Segurança do Painel Administrativo
    'security' => [
        'allowed_admin_ips'  => ['176.78.194.8'],
        'trusted_proxies'    => [], // Apenas preencher se existir proxy reverso verificado
        'session_lifetime'   => 1800, // 30 minutos de inatividade
        'max_login_attempts' => 5,
        'lockout_minutes'    => 15,
        'app_secret'         => 'ALTERAR_CHAVE_ALEATORIA_64_CHARS',
    ],

    // SMTP Autenticado (credenciais fora da pasta pública)
    'smtp' => [
        'enabled'    => false, // Ativar (true) após preencher username e password SMTP reais
        'host'       => 'mail.calculorotina.com',
        'port'       => 587,
        'encryption' => 'tls', // 'tls' (587) ou 'ssl' (465)
        'username'   => 'pedro@calculorotina.com',
        'password'   => '',
        'from_email' => 'pedro@calculorotina.com',
        'from_name'  => 'RotinaBoot — Calculorotina',
    ],

    // Pastas privadas fora do webroot
    'storage_path' => '/home/calculorotina/rotinaboot-storage',
    'backup_retention_days' => 30,
    'policy_version' => '2026.1',
];
