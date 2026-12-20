<?php

declare(strict_types=1);

namespace App\User\ValueObject;

/**
 * Email как логин: без учёта регистра и пробелов по краям.
 */
final class UserEmail
{
    public const int MAX_LENGTH = 180;

    public static function normalize(string $email): string
    {
        return strtolower(trim($email));
    }

    /** Только ASCII: похожие символы других алфавитов не создадут двойника существующего логина. */
    public static function isValid(string $email): bool
    {
        return \strlen($email) <= self::MAX_LENGTH && false !== filter_var($email, \FILTER_VALIDATE_EMAIL);
    }
}
