<?php

declare(strict_types=1);

/**
 * Общий каркас страниц, переведённых на контроллеры.
 *
 * @var string $title   заголовок страницы (он же h1)
 * @var string $content готовый HTML конкретной страницы
 */
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?></title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 860px; margin: 2rem auto; padding: 0 1rem; color: #1c1c1c; }
        h1 { font-size: 1.4rem; }
        h2 { font-size: 1.1rem; margin-top: 2rem; }
        nav { display: flex; flex-wrap: wrap; gap: .6rem; align-items: center; }
        nav a { margin-right: 0; }
        nav form { display: inline; }
        button.link { background: none; color: #2563eb; padding: 0; text-decoration: underline; }
        button.link:hover { background: none; color: #1d4ed8; }
        .flash { padding: .6rem 1rem; border-radius: 6px; margin: 1rem 0; }
        .flash.ok { background: #e6f6ec; color: #0a7a2f; }
        .flash.err { background: #fdecea; color: #b00020; }
        form.card { background: #f6f6f6; padding: 1rem; border-radius: 6px; display: grid; gap: .6rem; max-width: 420px; }
        form.card label { display: grid; gap: .2rem; font-size: .9rem; }
        form.card input[type=text], form.card input[type=email], form.card input[type=password], form.card select { padding: .45rem; border: 1px solid #ccc; border-radius: 4px; }
        .field-error { color: #b00020; font-size: .85rem; }
        form.card .row { display: flex; gap: .6rem; align-items: center; }
        button { padding: .5rem 1.2rem; border: 0; border-radius: 4px; background: #2563eb; color: #fff; cursor: pointer; }
        button:hover { background: #1d4ed8; }
        button.danger { background: #b00020; }
        button.danger:hover { background: #8f001a; }
        a.btn { display: inline-block; padding: .3rem .7rem; background: #eee; border-radius: 4px; text-decoration: none; color: #1c1c1c; }
        table { border-collapse: collapse; width: 100%; margin: .5rem 0 1rem; }
        th, td { border: 1px solid #ddd; padding: .45rem .6rem; text-align: left; font-size: .9rem; }
        th { background: #f0f0f0; }
        td .actions { display: flex; gap: .4rem; align-items: center; }
    </style>
</head>
<body>
    <nav>
        <a href="/">← Главная</a>
        <a href="/boards">Доски (CRUD)</a>

        <?php $currentUser = \App\Auth\Auth::user(); ?>
        <?php if ($currentUser === null): ?>
            <a href="/login">Вход</a>
            <a href="/register">Регистрация</a>
        <?php else: ?>
            <span>Вы вошли как <strong><?= e($currentUser->name) ?></strong></span>
            <form method="post" action="/logout">
                <button type="submit" class="link">Выйти</button>
            </form>
        <?php endif; ?>
    </nav>

    <h1><?= e($title) ?></h1>

    <?= $content ?>
</body>
</html>
