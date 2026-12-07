<?php

declare(strict_types=1);

/**
 * Конфиг для окружения dev (APP_ENV=dev).
 *
 * Возвращает вложенный массив параметров. Значения с префиксом "enc:"
 * хранятся зашифрованными — сгенерируй их утилитой:
 *
 *   docker compose exec php php bin/cipher.php encrypt "секрет"
 *
 * и вставь результат сюда. Расшифровка произойдёт автоматически при чтении
 * через Config::get() (ключ берётся из переменной окружения APP_CIPHER_KEY).
 */
return [
    'app' => [
        'name'  => 'WebTrello',
        'debug' => true,
    ],

    'db' => [
        // Доступы к БД зашифрованы тем же ключом APP_CIPHER_KEY, что и
        // остальные секреты. Открытых логина/пароля в конфиге нет.
        'host'     => 'enc:obtFzIukrdEb0LVL64HMIct+IyYGLg/xQKZ+vjcRChs=',
        'port'     => 'enc:3lDUpclZFN71wCU/Z6Cz2QpPyfCFbvR7ayQMcy3CUWE=',
        'name'     => 'enc:bbkp80EJKKTt0qps4hTCO/j798BbZ5F5SZ+Fpx2JkJY=',
        'username' => 'enc:G8RA2Ol75TUxpgeTXOc4FNdN0nt6v166tBJ7ULWPsrw=',
        'password' => 'enc:hHyqCA5s/sCZgvkigO2oZsBmJsgDl7Gcyjne1KtV5hf7aGfqVjL1FyjWIxYi3Ujf',
    ],

    // Сессии хранятся в таблице sessions (см. src/Session). lifetime — сколько
    // секунд сессия считается живой; по нему же работает sessions:gc
    'session' => [
        'lifetime' => 7200,
    ],

    // Пример секрета: зашифрованное значение (замените на своё после генерации)
    'secrets' => [
        'api_key' => 'enc:vjZPlw7Y9CxHXIG7Burbtu8wWhhgnWPZqTYTXu7GIsVYrYYn1uxqEwPTZwnjOXhQ',
    ],
];
