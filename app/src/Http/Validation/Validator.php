<?php

declare(strict_types=1);

namespace App\Http\Validation;

use Illuminate\Database\Capsule\Manager as Capsule;
use InvalidArgumentException;

/**
 * Минимальный валидатор параметров запроса.
 *
 * Правила задаются строкой в стиле Laravel:
 *
 *   'required|email|max:255|unique:users,email'
 *
 * Это своя реализация, без внешних зависимостей: поддерживаются ровно те
 * правила, которые нужны приложению. Валидатор возвращает только проверенные
 * поля — в бизнес-логику не попадают лишние параметры из формы.
 */
final class Validator
{
    /** @var array<string, mixed> */
    private array $validated = [];

    /** @var array<string, string> */
    private array $errors = [];

    /**
     * @param array<string, mixed>  $data
     * @param array<string, string> $rules
     */
    public function __construct(
        private readonly array $data,
        private readonly array $rules,
    ) {
    }

    /**
     * Проверяет данные и возвращает только прошедшие валидацию поля.
     *
     * @return array<string, mixed>
     * @throws ValidationException
     */
    public function validate(): array
    {
        foreach ($this->rules as $field => $ruleString) {
            $value = $this->data[$field] ?? null;

            foreach (explode('|', $ruleString) as $rule) {
                $value = $this->normalize($field, $value, $rule);
                $this->apply($field, $value, $rule);

                // На поле показываем первую ошибку — так форма не «кричит» пачкой
                if (isset($this->errors[$field])) {
                    break;
                }
            }

            if (!isset($this->errors[$field])) {
                $this->validated[$field] = $value;
            }
        }

        if ($this->errors !== []) {
            throw new ValidationException($this->errors);
        }

        return $this->validated;
    }

    private function normalize(string $field, mixed $value, string $rule): mixed
    {
        if (!is_string($value)) {
            return $value;
        }

        // Пароль не обрезаем: пробел по краям может быть частью пароля
        if (!str_contains($field, 'password')) {
            $value = trim($value);
        }

        // Email сравниваем и храним в нижнем регистре: Test@Example.com и
        // test@example.com — один и тот же адрес
        if ($rule === 'email') {
            $value = self::lower($value);
        }

        return $value;
    }

    private function apply(string $field, mixed $value, string $rule): void
    {
        [$name, $param] = array_pad(explode(':', $rule, 2), 2, null);

        switch ($name) {
            case 'required':
                if ($value === null || $value === '') {
                    $this->add($field, 'Поле обязательно для заполнения');
                }
                break;

            case 'string':
                if (!is_string($value)) {
                    $this->add($field, 'Ожидается строка');
                }
                break;

            case 'email':
                if (!is_string($value) || filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                    $this->add($field, 'Некорректный email');
                }
                break;

            case 'min':
                if (self::length((string) $value) < (int) $param) {
                    $this->add($field, "Минимум {$param} символов");
                }
                break;

            case 'max':
                if (self::length((string) $value) > (int) $param) {
                    $this->add($field, "Максимум {$param} символов");
                }
                break;

            case 'confirmed':
                // Поле подтверждения называется <поле>_confirmation
                if (($this->data[$field . '_confirmation'] ?? null) !== $value) {
                    $this->add($field, 'Пароли не совпадают');
                }
                break;

            case 'unique':
                // unique:таблица,колонка — проверка занятости значения в БД
                [$table, $column] = array_pad(explode(',', (string) $param), 2, $field);
                if (Capsule::table($table)->where($column, $value)->exists()) {
                    $this->add($field, 'Такое значение уже используется');
                }
                break;

            default:
                throw new InvalidArgumentException("Неизвестное правило валидации: {$name}");
        }
    }

    private function add(string $field, string $message): void
    {
        $this->errors[$field] ??= $message;
    }

    private static function length(string $value): int
    {
        // mbstring может быть не установлен в минимальном образе — тогда считаем
        // символы регуляркой: strlen() на UTF-8 дал бы байты, а не символы
        if (function_exists('mb_strlen')) {
            return mb_strlen($value, 'UTF-8');
        }

        return (int) preg_match_all('/./us', $value);
    }

    private static function lower(string $value): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }
}
