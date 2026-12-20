<?php

declare(strict_types=1);

namespace App\User\DTO;

use App\User\Query\UserEditData\UserEditData;
use App\User\ValueObject\UserEmail;
use App\User\ValueObject\UserRole;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Вход формы пользователя. Мутабельный: форма пишет в свойства напрямую.
 */
final class UserInput
{
    #[Assert\NotBlank(message: 'Укажите имя.')]
    #[Assert\Length(max: 120, maxMessage: 'Не длиннее {{ limit }} символов.')]
    public string $name = '';

    #[Assert\NotBlank(message: 'Укажите email.')]
    public string $email = '';

    #[Assert\NotNull(message: 'Выберите роль.')]
    public ?UserRole $role = null;

    /** Версия, с которой открыли форму. null -- создание. */
    public ?int $version = null;

    public static function fromEditData(UserEditData $user): self
    {
        $input = new self();
        $input->name = $user->name;
        $input->email = $user->email;
        $input->role = $user->role;
        $input->version = $user->version;

        return $input;
    }

    #[Assert\Callback]
    public function validateEmail(ExecutionContextInterface $context): void
    {
        if ('' !== trim($this->email) && !UserEmail::isValid(UserEmail::normalize($this->email))) {
            $context->buildViolation('Проверьте email: нужен адрес вида name@example.ru.')->atPath('email')->addViolation();
        }
    }
}
