<?php

declare(strict_types=1);

/**
 * Форма входа.
 *
 * @var array<string, string> $errors  ошибки по полям
 * @var array<string, mixed>  $old     ранее введённые значения (без пароля)
 * @var array{type: string, msg: string}|null $message
 */
?>
<?php if ($message !== null): ?>
    <div class="flash <?= e($message['type']) ?>"><?= e($message['msg']) ?></div>
<?php endif; ?>

<p>Ещё нет аккаунта? <a class="btn" href="/register">Зарегистрироваться</a></p>

<form class="card" method="post" action="/login" novalidate>
    <label>Email
        <input type="email" name="email" required maxlength="255"
               value="<?= e($old['email'] ?? '') ?>">
        <?php if (isset($errors['email'])): ?>
            <span class="field-error"><?= e($errors['email']) ?></span>
        <?php endif; ?>
    </label>

    <label>Пароль
        <input type="password" name="password" required maxlength="72"
               autocomplete="current-password">
        <?php if (isset($errors['password'])): ?>
            <span class="field-error"><?= e($errors['password']) ?></span>
        <?php endif; ?>
    </label>

    <div class="row">
        <button type="submit">Войти</button>
    </div>
</form>
