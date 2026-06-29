<?php
// frozen/config.php
// ВАЖНО: после установки поставь installed=true и удали/закрой install.php

return [
  // Если true — покажет подробные ошибки (в т.ч. причину HTTP 500) прямо в браузере.
  // На боевом домене держи false.
  'debug' => true,

  'db' => [
    'dsn'  => 'mysql:host=127.0.0.1;dbname=admin_frozen;charset=utf8mb4',
    'user' => 'admin_frozen',
    'pass' => 'ce[g(oh4r8mnwV^V',
  ],

  // Проект лежит в подпапке /frozen
  'base_path' => '',

  // Публичный адрес сайта (нужен для ссылок регистрации/сброса)
  'public_url' => 'https://frozen.ahooke.ru',

  // Ник главного администратора (не отображается в составе)
  'root_nick' => 'RootAdmin',

  // В конце установки поменяй на true
  'installed' => true,

  // Minecraft logs UI + ingest
  'logs' => [
    // MSK = UTC+3 (без летнего времени)
    'msk_offset_hours' => 3,

    // Секретный токен, который скрипт CNPC отправляет в X-Log-Token
    // ОБЯЗАТЕЛЬНО поменяй на свой длинный случайный.
    'ingest_token' => 'MNMNeLpO1xd9OKvbHff5hPATIBrWkJWmU8Jwh1cTuo72UZC87xdQ95asCQesQpor',

    // ClickHouse (локально). Frozen читает и удаляет логи напрямую из ClickHouse.
    // Держи ClickHouse на 127.0.0.1 и не открывай наружу.
    'clickhouse' => [
      'host' => '127.0.0.1',
      'port' => 8123,
      'db'   => 'admin_frozen_logs',
      'user' => 'frozen_logs',
      'pass' => 'xxW1:Yi@d:[X1wt%',
      'https' => false,
      'timeout' => 30,
    ],

    // Защита от слишком больших запросов
    'max_events_per_request' => 800,

    // Список "миров" (world label), которые ты вручную ставишь в скрипте.
    // Из этого списка строится выпадающий фильтр.
    'worlds' => [
      'lobby',
      'build1','build2','build3','build4','build5','build6',
      'build7','build8','build9','build10','build11','build12'
    ],

    // (опционально) базовый URL к иконкам предметов для отображения инвентаря
    // Формат имени файла: minecraft__stone.png (':' -> '__')
    'item_icon_base_url' => 'https://frozen.ahooke.ru/app/storage/icons',
  ],
];
