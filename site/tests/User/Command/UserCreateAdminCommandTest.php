<?php

declare(strict_types=1);

namespace App\Tests\User\Command;

use App\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class UserCreateAdminCommandTest extends KernelTestCase
{
    public function testCreatesAdministratorOnceAndPrintsPassword(): void
    {
        $tester = new CommandTester((new Application(self::bootKernel()))->find('app:user:create-admin'));

        self::assertSame(Command::SUCCESS, $tester->execute(['email' => 'First@Example.test', 'name' => 'Первый']));
        self::assertSame(1, preg_match('/Временный пароль: (\S{16})$/m', $tester->getDisplay(), $matches));
        $user = self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => 'first@example.test']);
        self::assertInstanceOf(User::class, $user);
        self::assertTrue($user->isActiveAdministrator());
        self::assertTrue($user->mustChangePassword());
        self::assertTrue(password_verify($matches[1] ?? '', $user->passwordHash()));

        self::assertSame(Command::FAILURE, $tester->execute(['email' => 'first@example.test', 'name' => 'Второй']));
        self::assertSame(Command::INVALID, $tester->execute(['email' => 'admin', 'name' => 'Запасной']));
    }
}
