<?php

declare(strict_types=1);

namespace App\User\Service;

final class TemporaryPasswordGenerator
{
    /** Без похожих символов (0/O, 1/l/I): пароль могут диктовать или переписывать. */
    private const string ALPHABET = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const int LENGTH = 16;

    public function generate(): string
    {
        $password = '';
        for ($i = 0; $i < self::LENGTH; ++$i) {
            $password .= self::ALPHABET[random_int(0, \strlen(self::ALPHABET) - 1)];
        }

        return $password;
    }
}
