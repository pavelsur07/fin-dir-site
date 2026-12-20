<?php

declare(strict_types=1);

namespace App\Tests\User\Controller;

use App\Tests\User\Builder\UserBuilder;
use App\User\Entity\User;
use App\User\ValueObject\UserRole;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Вход настоящей формой: проверяются provider, сериализация в сессию и её закрытие. */
final class UserLoginTest extends WebTestCase
{
    private const string NEW_PASSWORD = 'собственный пароль 1';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testEmailIsCaseInsensitiveAndSessionSurvivesRequests(): void
    {
        $this->persist(UserBuilder::anAdmin()->withName('Анна Петрова')->build());

        $this->logIn(' ADMIN@example.test ');

        self::assertResponseRedirects('/admin');
        $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-admin-sidebar] [data-admin-account]', 'Анна Петрова');
        $this->client->request('GET', '/admin/leads');
        self::assertResponseIsSuccessful();
    }

    public function testSessionDoesNotContainPasswordHash(): void
    {
        $user = UserBuilder::anAdmin()->build();
        $this->persist($user);
        $this->logIn($user->email());
        $this->client->request('GET', '/admin');

        $session = $this->client->getRequest()->getSession();
        self::assertStringNotContainsString($user->passwordHash(), serialize($session->all()));
    }

    public function testDisabledUserCannotLogIn(): void
    {
        $this->persist(UserBuilder::anAdmin()->disabled()->build());

        $this->logIn('admin@example.test');

        $this->assertLoginRejected();
    }

    public function testMalformedLoginIsRejectedWithoutServerError(): void
    {
        foreach (["bad\xff@example.test", "nul\0@example.test", "' OR 1=1 --"] as $login) {
            $this->logIn($login);
            $this->assertLoginRejected();
        }
    }

    public function testDisablingClosesOpenSession(): void
    {
        $this->assertSessionClosedAfter(static fn (User $user) => $user->disable(new \DateTimeImmutable()));
    }

    public function testPasswordResetClosesOpenSession(): void
    {
        $this->assertSessionClosedAfter(static fn (User $user) => $user->issueTemporaryPassword('$2y$04$other', new \DateTimeImmutable()));
    }

    public function testRoleChangeClosesOpenSession(): void
    {
        $this->assertSessionClosedAfter(static fn (User $user) => $user->edit($user->email(), $user->name(), UserRole::EDITOR, new \DateTimeImmutable()));
    }

    public function testEmailChangeClosesOpenSession(): void
    {
        $this->assertSessionClosedAfter(static fn (User $user) => $user->edit('renamed@example.test', $user->name(), $user->role(), new \DateTimeImmutable()));
    }

    public function testTemporaryPasswordOpensOnlyPasswordPage(): void
    {
        $this->persist(UserBuilder::anEditor()->withTemporaryPassword()->build());
        $this->logIn('editor@example.test');

        foreach (['/admin', '/admin/posts', '/admin/posts/new'] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseRedirects('/admin/password', null, $path);
        }
        $this->client->request('POST', '/admin/posts/1/publish');
        self::assertResponseRedirects('/admin/password');

        $this->client->request('GET', '/admin/password');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-admin-menu]');

        $sessionId = $this->sessionId();
        $this->changePassword(UserBuilder::PASSWORD, self::NEW_PASSWORD);
        self::assertResponseRedirects('/admin');
        self::assertNotSame($sessionId, $this->sessionId(), 'Скопированная cookie не переживает смену пароля.');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Пароль изменён.');

        // Новый пароль действует, временный -- нет.
        $this->client->submitForm('Выйти');
        $this->logIn('editor@example.test');
        $this->assertLoginRejected();
        $this->logIn('editor@example.test', self::NEW_PASSWORD);
        self::assertResponseRedirects('/admin');
    }

    public function testTemporaryPasswordAllowsLogout(): void
    {
        $this->persist(UserBuilder::anEditor()->withTemporaryPassword()->build());
        $this->logIn('editor@example.test');
        $this->client->request('GET', '/admin/password');

        $this->client->submitForm('Выйти');

        self::assertResponseRedirects('/admin/login');
        $this->client->request('GET', '/admin/password');
        self::assertResponseRedirects('/admin/login');
    }

    public function testPasswordChangeRejectsInvalidInput(): void
    {
        $this->persist(UserBuilder::anEditor()->withTemporaryPassword()->build());
        $this->logIn('editor@example.test');

        foreach ([
            'Текущий пароль указан неверно' => ['wrong', self::NEW_PASSWORD, self::NEW_PASSWORD],
            'должен отличаться' => [UserBuilder::PASSWORD, UserBuilder::PASSWORD, UserBuilder::PASSWORD],
            'Не короче 12 символов' => [UserBuilder::PASSWORD, 'short', 'short'],
            'Пароль слишком длинный' => [UserBuilder::PASSWORD, str_repeat('я', 2100), str_repeat('я', 2100)],
            'Пароли не совпадают' => [UserBuilder::PASSWORD, self::NEW_PASSWORD, self::NEW_PASSWORD.'2'],
        ] as $message => [$current, $new, $repeat]) {
            $this->client->request('GET', '/admin/password');
            $this->changePassword($current, $new, $repeat);
            self::assertResponseStatusCodeSame(422, $message);
            self::assertSelectorTextContains('main form', $message);
        }

        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/admin/password');
    }

    public function testFallbackAdminHasNoPasswordPage(): void
    {
        $this->logIn('admin');
        $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('a[href="/admin/password"]');

        $this->client->request('GET', '/admin/password');
        self::assertResponseStatusCodeSame(404);
    }

    /** @param \Closure(User): void $change */
    private function assertSessionClosedAfter(\Closure $change): void
    {
        $this->persist(UserBuilder::anAdmin()->build());
        $this->logIn('admin@example.test');
        $this->client->request('GET', '/admin/users');
        self::assertResponseIsSuccessful();

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $user = $entityManager->getRepository(User::class)->findOneBy(['email' => 'admin@example.test']);
        self::assertInstanceOf(User::class, $user);
        $change($user);
        $entityManager->flush();

        $this->client->request('GET', '/admin/users');
        self::assertResponseRedirects('/admin/login');
    }

    private function assertLoginRejected(): void
    {
        self::assertResponseRedirects('/admin/login');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Неверный логин или пароль');
    }

    private function sessionId(): string
    {
        return $this->client->getCookieJar()->get('MOCKSESSID', '/admin')?->getValue() ?? self::fail('Нет cookie сессии.');
    }

    private function changePassword(string $current, string $new, ?string $repeat = null): void
    {
        $this->client->submitForm('Сменить пароль', [
            'password_change[currentPassword]' => $current,
            'password_change[newPassword][first]' => $new,
            'password_change[newPassword][second]' => $repeat ?? $new,
        ]);
    }

    private function logIn(string $login, string $password = UserBuilder::PASSWORD): void
    {
        $this->client->request('GET', '/admin/login');
        $this->client->submitForm('Войти', ['_username' => $login, '_password' => $password]);
    }

    private function persist(User $user): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($user);
        $entityManager->flush();
    }
}
