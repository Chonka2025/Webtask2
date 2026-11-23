<?php

declare(strict_types=1);

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

/**
 * Таблица sessions — серверные сессии в PostgreSQL.
 *
 * Раньше PHP хранил сессии в файлах /tmp (session.save_handler=files): они
 * терялись при пересоздании контейнера, не виделись из другого контейнера и
 * чистились вероятностным GC. Теперь сессия — обычная строка в БД, её видно
 * через psql, а чистит её наша консольная команда sessions:gc по крону.
 *
 * Поля:
 *  - id            — идентификатор сессии (PHP генерирует 26+ символов base64);
 *  - user_id       — задел под будущий логин (сейчас всегда NULL);
 *  - payload       — сериализованные данные сессии (тот же формат, что в файле);
 *  - last_activity — unix-время последнего обращения (для GC);
 *  - ip/user_agent — откуда пришла сессия (диагностика, не для безопасности).
 */
return new class extends Migration
{
    public function up(): void
    {
        Capsule::schema()->create('sessions', function (Blueprint $table) {
            $table->string('id', 128)->primary();
            $table->unsignedInteger('user_id')->nullable();
            $table->text('payload');
            $table->integer('last_activity');

            // varchar(45) — максимум для IPv6 в текстовом виде
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();

            // GC удаляет по last_activity, поэтому индекс обязателен:
            // без него каждый запуск sessions:gc читал бы всю таблицу
            $table->index('last_activity', 'idx_sessions_last_activity');
        });
    }

    public function down(): void
    {
        Capsule::schema()->drop('sessions');
    }
};
