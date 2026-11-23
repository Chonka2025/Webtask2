<?php

declare(strict_types=1);

/**
 * Список досок и форма создания/редактирования.
 *
 * @var \Illuminate\Support\Collection<int, \App\Models\Board> $boards
 * @var \Illuminate\Support\Collection<int, \App\Models\User>  $users
 * @var \App\Models\Board|null                                 $editing
 * @var array{type: string, msg: string}|null                   $message
 */
?>
<?php if ($message !== null): ?>
    <div class="flash <?= e($message['type']) ?>"><?= e($message['msg']) ?></div>
<?php endif; ?>

<h2><?= $editing !== null ? 'Редактирование доски #' . (int) $editing->board_id : 'Новая доска' ?></h2>

<form class="card" method="post"
      action="<?= $editing !== null ? '/boards/' . (int) $editing->board_id : '/boards' ?>">
    <label>Название
        <input type="text" name="title" required maxlength="255"
               value="<?= e($editing->title ?? '') ?>">
    </label>

    <label>Владелец
        <select name="owner_user_id" required>
            <?php foreach ($users as $u): ?>
                <option value="<?= (int) $u->user_id ?>"
                    <?= (int) ($editing->owner_user_id ?? 0) === (int) $u->user_id ? 'selected' : '' ?>>
                    <?= e($u->name) ?> (<?= e($u->email) ?>)
                </option>
            <?php endforeach; ?>
        </select>
    </label>

    <label class="row">
        <input type="checkbox" name="is_public" <?= !empty($editing->is_public) ? 'checked' : '' ?>>
        Публичная доска
    </label>

    <div class="row">
        <button type="submit"><?= $editing !== null ? 'Сохранить' : 'Создать' ?></button>
        <?php if ($editing !== null): ?>
            <a class="btn" href="/boards">Отмена</a>
        <?php endif; ?>
    </div>
</form>

<h2>Все доски (<?= count($boards) ?>)</h2>

<?php if ($boards->isEmpty()): ?>
    <p>Досок пока нет — создайте первую выше.</p>
<?php else: ?>
    <table>
        <tr>
            <th>id</th><th>Название</th><th>Владелец</th><th>Публичная</th><th>Создана</th><th>Действия</th>
        </tr>
        <?php foreach ($boards as $b): ?>
            <tr>
                <td><?= (int) $b->board_id ?></td>
                <td><?= e($b->title) ?></td>
                <td><?= e($b->owner->name ?? '—') ?></td>
                <td><?= $b->is_public ? 'да' : 'нет' ?></td>
                <td><?= e((string) $b->created_datetime) ?></td>
                <td>
                    <div class="actions">
                        <a class="btn" href="/boards/<?= (int) $b->board_id ?>/edit">править</a>
                        <form method="post" action="/boards/<?= (int) $b->board_id ?>/delete"
                              style="display:inline"
                              onsubmit="return confirm('Удалить доску «<?= e($b->title) ?>»?')">
                            <button class="danger" type="submit">удалить</button>
                        </form>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>
<?php endif; ?>
