<?php

declare(strict_types=1);

namespace App\User\DTO;

use Symfony\Component\Validator\Constraints as Assert;

final class PasswordChangeInput
{
    #[Assert\NotBlank(message: 'Введите текущий пароль.')]
    #[Assert\Length(max: 4096, maxMessage: 'Пароль слишком длинный.')]
    public string $currentPassword = '';

    #[Assert\NotBlank(message: 'Введите новый пароль.')]
    // Предел хешера -- 4096 байт, а Length считает символы: 1000 символов UTF-8 в него помещаются всегда.
    #[Assert\Length(min: 12, max: 1000, minMessage: 'Не короче {{ limit }} символов.', maxMessage: 'Пароль слишком длинный.')]
    public string $newPassword = '';
}
