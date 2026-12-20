<?php

declare(strict_types=1);

namespace App\Tests\User\Entity;

use App\Tests\User\Builder\UserBuilder;
use App\User\Entity\User;
use App\User\ValueObject\UserRole;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UserTest extends TestCase
{
    public function testNewUserMustChangeTemporaryPassword(): void
    {
        $now = new \DateTimeImmutable('2026-12-20');
        $user = new User(' Anna@Example.RU ', ' Анна ', UserRole::EDITOR, 'temporary-hash', $now);

        self::assertSame('anna@example.ru', $user->email());
        self::assertSame('Анна', $user->name());
        self::assertTrue($user->mustChangePassword());

        $user->changePassword('own-hash', $now);
        self::assertFalse($user->mustChangePassword());

        $user->issueTemporaryPassword('another-hash', $now);
        self::assertTrue($user->mustChangePassword());
        self::assertSame('another-hash', $user->passwordHash());
    }

    public function testOnlyEnabledAdminIsActiveAdministrator(): void
    {
        $now = new \DateTimeImmutable('2026-12-20');
        $admin = UserBuilder::anAdmin()->build();
        self::assertTrue($admin->isActiveAdministrator());
        self::assertFalse(UserBuilder::anEditor()->build()->isActiveAdministrator());

        $admin->disable($now);
        self::assertFalse($admin->isActiveAdministrator());
        $admin->enable($now);
        self::assertTrue($admin->isActiveAdministrator());
    }

    /** @return iterable<string, array{string}> */
    public static function invalidEmails(): iterable
    {
        yield 'логин запасного входа' => ['admin'];
        yield 'похожая кириллица' => ['аdmin@example.ru'];
        yield 'слишком длинный' => [str_repeat('a', 60).'@'.str_repeat('b', 60).'.'.str_repeat('c', 60).'.ru'];
    }

    #[DataProvider('invalidEmails')]
    public function testRejectsInvalidEmail(string $email): void
    {
        $this->expectException(\InvalidArgumentException::class);

        UserBuilder::anAdmin()->withEmail($email)->build();
    }
}
