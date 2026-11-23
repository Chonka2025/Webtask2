<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controller;
use App\Http\HttpException;
use App\Http\Response;

/**
 * Fallback-контроллер для страниц, которые ещё не переведены на роутер.
 *
 * Смысл: единая точка входа уже есть (public/index.php), но старые страницы
 * остаются обычными PHP-скриптами. Они переехали из web-корня в app/legacy/,
 * чтобы их нельзя было дёрнуть напрямую и обойти роутер, и подключаются здесь
 * по белому списку. URL при этом не меняются.
 *
 * Белый список, а не «подключить любой файл по пути»: иначе имя файла из URL
 * стало бы произвольным include (path traversal).
 */
final class LegacyController extends Controller
{
    /**
     * URL => файл относительно app/legacy/.
     *
     * health.php и metrics.php здесь отсутствуют намеренно: это инфраструктурные
     * эндпоинты, их опрашивают healthcheck и Prometheus, и nginx отдаёт их
     * точными location'ами напрямую в php-fpm.
     */
    private const PAGES = [
        '/'                    => 'home.php',
        '/index.php'           => 'home.php',
        '/demo/cpu.php'        => 'demo/cpu.php',
        '/demo/error.php'      => 'demo/error.php',
        '/demo/slow.php'       => 'demo/slow.php',
        '/demo/write-fail.php' => 'demo/write-fail.php',
    ];

    public function handle(array $params = []): Response
    {
        $path = $this->request->path();
        $file = self::PAGES[$path] ?? null;

        if ($file === null) {
            throw new HttpException(404, 'Такой страницы нет');
        }

        // Метка route для метрик должна остаться прежней: иначе после перехода
        // на единую точку входа все legacy-страницы схлопнулись бы в /index.php
        // и панели дашборда потеряли бы разбивку по страницам
        $_SERVER['APP_ROUTE'] = $path;

        ob_start();
        require dirname(__DIR__, 3) . '/legacy/' . $file;
        $body = (string) ob_get_clean();

        // Страница могла выставить статус сама (demo/error.php отдаёт 500)
        $status = http_response_code();

        return new Response($body, $status === false ? 200 : $status);
    }
}
