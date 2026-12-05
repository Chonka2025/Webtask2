<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Request;
use App\Http\Responses\ErrorResponse;
use App\Http\Responses\ResponseModel;
use App\Http\Validation\ValidationException;
use App\Http\Validation\Validator;

/**
 * Запрос с параметрами, проверкой и полезной логикой.
 *
 * Идея: контроллер не разбирает форму сам, а создаёт конкретный Request и
 * вызывает handle(). Request знает:
 *  - какие параметры обязательны и по каким правилам проверяются (rules());
 *  - что сделать с проверенными данными (execute()).
 *
 * Получается три слоя: HTTP-обёртка (App\Http\Request) → валидируемый запрос
 * (этот класс) → HTTP-ответ (App\Http\Response). Контроллер только связывает
 * результат с шаблоном или редиректом.
 */
abstract class AbstractRequest
{
    /**
     * Поля, которые нельзя возвращать в форму после ошибки:
     * пароль не должен попадать обратно в HTML и в старые значения.
     *
     * @var list<string>
     */
    protected array $except = ['password', 'password_confirmation'];

    public function __construct(protected readonly Request $request)
    {
    }

    /**
     * Правила валидации: поле => 'required|email|max:255|...'.
     *
     * @return array<string, string>
     */
    abstract protected function rules(): array;

    /**
     * Полезная работа после успешной валидации.
     *
     * @param array<string, mixed> $data проверенные данные (только поля из rules())
     */
    abstract protected function execute(array $data): ResponseModel;

    /**
     * Проверить параметры и выполнить операцию.
     *
     * Ошибку валидации не бросаем наружу: она штатный результат формы, поэтому
     * возвращается такой же моделью, как и успех. Исключение — программные
     * ошибки в execute(), их контроллер не должен скрывать.
     */
    final public function handle(): ResponseModel
    {
        try {
            $data = (new Validator($this->request->all(), $this->rules()))->validate();
        } catch (ValidationException $e) {
            return new ErrorResponse(
                'Проверьте правильность заполнения формы',
                $e->errors(),
                $this->oldInput(),
            );
        }

        return $this->execute($data);
    }

    /** Параметр исходного запроса — для проверок, которым мало правил. */
    protected function input(string $key, mixed $default = null): mixed
    {
        return $this->request->input($key, $default);
    }

    /**
     * Введённые значения без чувствительных полей.
     *
     * @return array<string, mixed>
     */
    protected function oldInput(): array
    {
        return array_diff_key($this->request->all(), array_flip($this->except));
    }
}
