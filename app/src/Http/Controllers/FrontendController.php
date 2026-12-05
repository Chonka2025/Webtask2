<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Auth\Auth;
use App\Http\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Response;
use App\Http\Responses\ResponseModel;
use App\Session\Session;

/**
 * Пользовательские страницы: регистрация, вход, выход.
 *
 * Контроллер намеренно «тонкий»: параметры и бизнес-логика живут в
 * RegisterRequest/LoginRequest, а здесь только выбор шаблона и превращение
 * модели результата в HTTP-ответ. Ошибки валидации — 422 и та же форма с
 * введёнными значениями, успех — флеш и редирект (Post/Redirect/Get).
 */
final class FrontendController extends Controller
{
    public function showRegister(): Response
    {
        if (Auth::check()) {
            return $this->redirect('/boards');
        }

        return $this->view('auth/register', [
            'title'   => 'Регистрация',
            'errors'  => [],
            'old'     => [],
            'message' => null,
        ]);
    }

    public function register(): Response
    {
        $result = (new RegisterRequest($this->request))->handle();

        return $this->respond($result, 'auth/register', 'Регистрация');
    }

    public function showLogin(): Response
    {
        if (Auth::check()) {
            return $this->redirect('/boards');
        }

        return $this->view('auth/login', [
            'title'   => 'Вход',
            'errors'  => [],
            'old'     => [],
            'message' => null,
        ]);
    }

    public function login(): Response
    {
        $result = (new LoginRequest($this->request))->handle();

        return $this->respond($result, 'auth/login', 'Вход');
    }

    public function logout(): Response
    {
        Auth::logout();

        // Сообщение кладём уже в новую сессию: старая удалена вместе с cookie
        Session::flash('ok', 'Вы вышли из аккаунта');

        return $this->redirect('/boards');
    }

    /**
     * Превратить модель результата в HTTP-ответ.
     *
     * Успех: флеш-сообщение и редирект на доски — там оно и покажется.
     * Ошибка: форма заново, статус 422, ошибки по полям и старые значения.
     */
    private function respond(ResponseModel $result, string $view, string $title): Response
    {
        if ($result->success()) {
            Session::flash('ok', $result->message());

            return $this->redirect('/boards');
        }

        return $this->view($view, [
            'title'   => $title,
            'errors'  => $result->errors(),
            'old'     => $result->old(),
            'message' => ['type' => 'err', 'msg' => $result->message()],
        ], 422);
    }
}
