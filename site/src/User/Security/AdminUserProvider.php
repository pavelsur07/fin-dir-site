<?php

declare(strict_types=1);

namespace App\User\Security;

use App\User\Query\UserCredentials\UserCredentials;
use App\User\Query\UserCredentials\UserCredentialsQuery;
use App\User\ValueObject\UserEmail;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Отключённый пользователь для firewall не существует: войти нельзя, а открытая сессия
 * закрывается на следующем запросе -- refreshUser() вызывается каждый раз.
 *
 * @implements UserProviderInterface<AdminPrincipal>
 */
final class AdminUserProvider implements UserProviderInterface
{
    public function __construct(private readonly UserCredentialsQuery $query)
    {
    }

    public function loadUserByIdentifier(string $identifier): AdminPrincipal
    {
        $email = UserEmail::normalize($identifier);

        // Не email (запасной admin, мусор, битый UTF-8) -- в базу не ходим.
        return $this->principal(UserEmail::isValid($email) ? $this->query->findActiveByEmail($email) : null, $identifier);
    }

    public function refreshUser(UserInterface $user): AdminPrincipal
    {
        if (!$user instanceof AdminPrincipal) {
            throw new UnsupportedUserException(\sprintf('Unsupported user class "%s".', $user::class));
        }

        return $this->principal($this->query->findActiveById($user->id), $user->getUserIdentifier());
    }

    public function supportsClass(string $class): bool
    {
        return AdminPrincipal::class === $class;
    }

    private function principal(?UserCredentials $credentials, string $identifier): AdminPrincipal
    {
        if (null === $credentials) {
            $exception = new UserNotFoundException('User not found or disabled.');
            $exception->setUserIdentifier($identifier);

            throw $exception;
        }

        return AdminPrincipal::fromCredentials($credentials);
    }
}
