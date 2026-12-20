<?php

declare(strict_types=1);

namespace App\User\ValueObject;

enum UserRole: string
{
    case ADMIN = 'admin';
    case EDITOR = 'editor';

    public function label(): string
    {
        return match ($this) {
            self::ADMIN => 'Администратор',
            self::EDITOR => 'Редактор',
        };
    }

    /** Роль Symfony Security. Что администратор может всё, что и редактор, -- role_hierarchy в security.yaml. */
    public function securityRole(): string
    {
        return match ($this) {
            self::ADMIN => 'ROLE_ADMIN',
            self::EDITOR => 'ROLE_EDITOR',
        };
    }
}
