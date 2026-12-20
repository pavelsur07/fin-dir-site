<?php

declare(strict_types=1);

namespace App\Tests\User\Controller;

use App\Tests\User\Builder\UserBuilder;
use App\User\Entity\User;
use App\User\Security\AdminUserProvider;
use App\User\ValueObject\UserRole;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AdminUserTest extends WebTestCase
{
    private KernelBrowser $client;
    private User $admin;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->admin = UserBuilder::anAdmin()->build();
        $this->persist($this->admin);
        // В своей строке списка форм нет: CSRF-токен для post() берётся из чужой.
        $this->persist(UserBuilder::anEditor()->withEmail('token@example.test')->build());
        $this->client->loginUser(self::getContainer()->get(AdminUserProvider::class)->loadUserByIdentifier('admin@example.test'), 'admin');
    }

    public function testCreatedUserLogsInWithIssuedPassword(): void
    {
        $this->client->request('GET', '/admin/users/new');
        $this->client->submitForm('Создать пользователя', ['user[name]' => 'Редактор', 'user[email]' => 'New@Example.test', 'user[role]' => 'editor']);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        $password = $this->client->getCrawler()->filter('[data-admin-password]')->text();
        self::assertSame(16, \strlen($password));
        $user = $this->find('new@example.test');
        self::assertSame(UserRole::EDITOR, $user->role());
        self::assertNotSame($password, $user->passwordHash());

        $this->client->request('GET', '/admin/users');
        self::assertStringNotContainsString($password, (string) $this->client->getResponse()->getContent());
        $this->client->submitForm('Выйти');
        $this->client->request('GET', '/admin/login');
        $this->client->submitForm('Войти', ['_username' => 'new@example.test', '_password' => $password]);
        self::assertResponseRedirects('/admin');
        $this->client->followRedirect();
        self::assertResponseRedirects('/admin/password');
    }

    public function testCreateRejectsInvalidInput(): void
    {
        $this->client->request('GET', '/admin/users/new');
        $this->client->submitForm('Создать пользователя', ['user[name]' => ' ', 'user[email]' => 'admin']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main form', 'Укажите имя');
        self::assertSelectorTextContains('main form', 'Проверьте email');
        self::assertSelectorTextContains('main form', 'Выберите роль');
    }

    public function testDuplicateEmailIsRejected(): void
    {
        $this->client->request('GET', '/admin/users/new');
        $this->client->submitForm('Создать пользователя', ['user[name]' => 'Двойник', 'user[email]' => 'ADMIN@example.test', 'user[role]' => 'admin']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main form', 'Пользователь с таким email уже есть');
    }

    public function testEditChangesNameEmailAndRole(): void
    {
        $editor = $this->persist(UserBuilder::anEditor()->build());
        $this->client->request('GET', '/admin/users/'.$editor->id().'/edit');
        $this->client->submitForm('Сохранить', ['user[name]' => 'Новое имя', 'user[email]' => 'renamed@example.test', 'user[role]' => 'admin']);

        self::assertResponseRedirects('/admin/users');
        $user = $this->find('renamed@example.test');
        self::assertSame('Новое имя', $user->name());
        self::assertSame(UserRole::ADMIN, $user->role());
    }

    public function testStaleFormDoesNotRestoreRole(): void
    {
        $second = $this->persist(UserBuilder::anAdmin()->withEmail('second@example.test')->build());
        $this->client->request('GET', '/admin/users/'.$second->id().'/edit');
        // Пока форма открыта, другой администратор понизил пользователя.
        $user = $this->find('second@example.test');
        $user->edit($user->email(), $user->name(), UserRole::EDITOR, new \DateTimeImmutable());
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->client->submitForm('Сохранить', ['user[name]' => 'Переименован']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role="alert"]', 'изменили в другом окне');
        self::assertSame(UserRole::EDITOR, $this->find('second@example.test')->role());
    }

    public function testLastAdministratorKeepsAccess(): void
    {
        // Отключённый администратор и редактор не считаются.
        $this->persist(UserBuilder::anAdmin()->withEmail('disabled@example.test')->disabled()->build());
        $this->persist(UserBuilder::anEditor()->build());

        $this->client->request('GET', '/admin/users/'.$this->admin->id().'/edit');
        $this->client->submitForm('Сохранить', ['user[role]' => 'editor']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main form', 'единственный активный администратор');

        $this->post($this->admin->id(), 'disable');
        self::assertResponseRedirects('/admin/users');
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'единственный активный администратор');
        self::assertTrue($this->find('admin@example.test')->isActiveAdministrator());
    }

    public function testDisableAndEnable(): void
    {
        $second = $this->persist(UserBuilder::anAdmin()->withEmail('second@example.test')->build());

        $this->post($second->id(), 'disable');
        self::assertResponseRedirects('/admin/users');
        self::assertTrue($this->find('second@example.test')->isDisabled());

        $this->post($second->id(), 'enable');
        self::assertFalse($this->find('second@example.test')->isDisabled());
    }

    public function testResetPasswordIssuesNewTemporaryPassword(): void
    {
        $editor = $this->persist(UserBuilder::anEditor()->build());
        $oldHash = $editor->passwordHash();

        $this->post($editor->id(), 'reset-password');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        $password = $this->client->getCrawler()->filter('[data-admin-password]')->text();
        $user = $this->find('editor@example.test');
        self::assertTrue($user->mustChangePassword());
        self::assertNotSame($oldHash, $user->passwordHash());
        self::assertTrue(password_verify($password, $user->passwordHash()));
    }

    public function testActionsRequireCsrfTokenAndExistingUser(): void
    {
        $editor = $this->persist(UserBuilder::anEditor()->build());
        foreach (['disable', 'enable', 'reset-password'] as $action) {
            $this->client->request('POST', '/admin/users/'.$editor->id().'/'.$action, ['_token' => 'forged']);
            self::assertResponseStatusCodeSame(403, $action);
        }
        self::assertFalse($this->find('editor@example.test')->isDisabled());

        $this->post(999999, 'disable');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/admin/users/999999/edit');
        self::assertResponseStatusCodeSame(404);
    }

    public function testOwnRowOffersNoLockout(): void
    {
        $this->client->request('GET', '/admin/users');

        self::assertSelectorExists('#user-actions-'.$this->admin->id().' a[href="/admin/password"]');
        self::assertSelectorNotExists('#user-actions-'.$this->admin->id().' form');
    }

    private function post(?int $id, string $action): void
    {
        $token = $this->client->request('GET', '/admin/users')->filter('main input[name="_token"]')->first()->attr('value');
        $this->client->request('POST', '/admin/users/'.$id.'/'.$action, ['_token' => $token]);
    }

    private function persist(User $user): User
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($user);
        $entityManager->flush();

        return $user;
    }

    private function find(string $email): User
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $user = $entityManager->getRepository(User::class)->findOneBy(['email' => $email]);
        self::assertInstanceOf(User::class, $user);

        return $user;
    }
}
