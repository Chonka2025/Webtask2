<?php

declare(strict_types=1);

/**
 * Форма регистрации.
 *
 * @var array<string, string> $errors  ошибки по полям
 * @var array<string, mixed>  $old     ранее введённые значения (без паролей)
 * @var array{type: string, msg: string}|null $message
 */
?>
<?php if ($message !== null): ?>
    <div class="flash <?= e($message['type']) ?>"><?= e($message['msg']) ?></div>
<?php endif; ?>

<p>Уже есть аккаунт? <a class="btn" href="/login">Войти</a></p>

<form class="card" method="post" action="/register" novalidate>
    <label>Имя
        <input type="text" name="name" required maxlength="255"
               value="<?= e($old['name'] ?? '') ?>">
        <?php if (isset($errors['name'])): ?>
            <span class="field-error"><?= e($errors['name']) ?></span>
        <?php endif; ?>
    </label>

    <label>Email
        <input type="email" name="email" required maxlength="255"
               value="<?= e($old['email'] ?? '') ?>">
        <?php if (isset($errors['email'])): ?>
            <span class="field-error"><?= e($errors['email']) ?></span>
        <?php endif; ?>
    </label>

    <label>Пароль
        <input type="password" name="password" required minlength="8" maxlength="72"
               autocomplete="new-password">
        <?php if (isset($errors['password'])): ?>
            <span class="field-error"><?= e($errors['password']) ?></span>
        <?php endif; ?>
    </label>

    <label>Пароль ещё раз
        <input type="password" name="password_confirmation" required minlength="8" maxlength="72"
               autocomplete="new-password">
    </label>

    <div class="row">
        <button type="submit">Зарегистрироваться</button>
    </div>
</form>
