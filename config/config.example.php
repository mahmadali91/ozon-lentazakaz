<?php
/**
 * Пример конфигурации. Веб-установщик (/install) создаёт config/config.php автоматически.
 * Можно создать вручную: скопируйте этот файл в config/config.php и заполните значения.
 */
return [
    'app' => [
        'name'          => 'Лента заказов Ozon',
        'url'           => 'https://oz.linkoz.ru',   // без слеша на конце
        'key'           => '',                        // base64 от 32 случайных байт; шифрует Client-Id/Api-Key — не меняйте после запуска!
        'debug'         => false,
        'timezone'      => 'Europe/Moscow',
        'support_email' => 'admin@linkoz.ru',
        'support_phone' => '+79913004737',
        'trial_plan'    => 'pro',                     // какой тариф выдаётся на пробный период
        'trial_days'    => 7,
        'trial_reports' => 2,                         // пробный период: сколько месяцев «Финансов» загружать
    ],

    'db' => [
        'host'    => 'localhost',
        'port'    => 3306,
        'name'    => 'mahmadgv_oz',
        'user'    => 'mahmadgv_oz',    // на Beget имя пользователя БД = имя базы
        'pass'    => '',
        'charset' => 'utf8mb4',
    ],

    'mail' => [
        'from'      => 'noreply@linkoz.ru',
        'from_name' => 'Лента заказов Ozon',
    ],

    // Уведомления в Telegram: создайте бота у @BotFather и впишите токен и имя (без @)
    'telegram' => [
        'bot_token'    => '',
        'bot_username' => '',
    ],

    // Оплата через ЮKassa (https://yookassa.ru). Пусто — оплата отключена, тарифы выдаёт администратор.
    'yookassa' => [
        'shop_id'      => '',
        'secret_key'   => '',
        'send_receipt' => false,   // true — передавать чек (54-ФЗ), если подключена онлайн-касса ЮKassa
        'vat_code'     => 1,       // 1 — без НДС
    ],

    // Секрет для запуска синхронизации по URL (если нет cron): https://site/cron-run?key=SECRET
    'cron' => [
        'secret' => '',
    ],

    // Адреса API Ozon (менять не нужно; можно указать мок для тестов — tools/mock-ozon.php)
    'ozon' => [
        'timeout' => 40,
        'hosts'   => [
            'seller'      => 'https://api-seller.ozon.ru',
            'performance' => 'https://api-performance.ozon.ru',
        ],
    ],
];
