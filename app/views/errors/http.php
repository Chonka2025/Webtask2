<?php

declare(strict_types=1);

/**
 * Страница ошибки. Рендерится из Response::error() напрямую, без layout:
 * на 500 layout может быть недоступен, а страница должна открыться всегда.
 *
 * @var int    $status HTTP-статус
 * @var string $title  короткое название ошибки
 * @var string $detail пояснение (может быть пустым)
 */
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $status ?> — <?= e($title) ?></title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 640px; margin: 4rem auto; padding: 0 1rem; color: #1c1c1c; }
        .code { font-size: 3rem; font-weight: 700; color: #b00020; line-height: 1; }
        p { color: #555; }
        a { color: #2563eb; }
    </style>
</head>
<body>
    <div class="code"><?= (int) $status ?></div>
    <h1><?= e($title) ?></h1>
    <?php if ($detail !== ''): ?>
        <p><?= e($detail) ?></p>
    <?php endif; ?>
    <p><a href="/">На главную</a></p>
</body>
</html>
