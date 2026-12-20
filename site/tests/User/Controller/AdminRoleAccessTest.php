<?php

declare(strict_types=1);

namespace App\Tests\User\Controller;

use App\Shared\Exception\Conflict;
use App\Shared\Exception\NotFound;
use App\Tests\ClientCase\Builder\ClientCaseBuilder;
use App\Tests\Lead\Builder\LeadBuilder;
use App\Tests\User\Builder\UserBuilder;
use App\User\Entity\User;
use App\User\Security\AdminUserProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\AccessMapInterface;

final class AdminRoleAccessTest extends WebTestCase
{
    /** Всё, что открыто редактору. Новый маршрут вне этого списка обязан отвечать ему 403. */
    private const string EDITOR_ROUTES = '/^admin_(dashboard|password|post_.+|case_.+|doc_.+|docs?)$/';
    private const array PUBLIC_ROUTES = ['admin_login', 'admin_logout', '_logout_admin'];

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testEditorReachesOnlyAllowedRoutes(): void
    {
        $this->logInAs(UserBuilder::anEditor()->build());
        $router = self::getContainer()->get(RouterInterface::class);
        $checked = ['allowed' => 0, 'forbidden' => 0];

        foreach ($router->getRouteCollection() as $name => $route) {
            if (!str_starts_with($route->getPath(), '/admin') || \in_array($name, self::PUBLIC_ROUTES, true)) {
                continue;
            }

            $path = strtr($route->getPath(), [
                '{id}' => '999999',
                '{action}' => 'publish',
                '{uuid}' => '00000000-0000-4000-8000-000000000001',
                '{preparation}' => 'p',
                '{attempt}' => 'a',
                '{image}' => 'ffffffffffffffffffffffffffffffff',
                '{key}' => '00000000-0000-4000-8000-000000000002',
            ]);
            self::assertStringNotContainsString('{', $path, $name);
            foreach ($route->getMethods() as $method) {
                $denied = $this->deniedRoles($method, $path);
                if (1 === preg_match(self::EDITOR_ROUTES, $name)) {
                    self::assertSame([], $denied, $method.' '.$name);
                    ++$checked['allowed'];
                } else {
                    self::assertSame(['ROLE_ADMIN'], $denied, $method.' '.$name);
                    ++$checked['forbidden'];
                }
            }
        }

        self::assertGreaterThan(8, $checked['allowed']);
        self::assertGreaterThan(15, $checked['forbidden']);
    }

    public function testNewAdminAddressRequiresAdministratorByDefault(): void
    {
        $accessMap = self::getContainer()->get('security.access_map');
        self::assertInstanceOf(AccessMapInterface::class, $accessMap);

        foreach (['/admin/future-section', '/admin/postscript', '/admin/password-export', '/admin/docs-export'] as $path) {
            self::assertSame(['ROLE_ADMIN'], $accessMap->getPatterns(Request::create($path))[0], $path);
        }
    }

    public function testEditorCreatesAndPublishesCase(): void
    {
        $case = ClientCaseBuilder::aCase()->withSlug('editor-case')->build();
        self::getContainer()->get(EntityManagerInterface::class)->persist($case);
        $this->logInAs(UserBuilder::anEditor()->build());
        $this->client->request('GET', '/admin/cases/'.$case->id().'/edit');

        $this->client->submitForm('Опубликовать');

        self::assertResponseRedirects('/admin/cases/'.$case->id().'/edit');
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Кейс опубликован.');
    }

    public function testEditorSeesNoLeadData(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist(LeadBuilder::aLead()->withName('Секретный Клиент')->build());
        $entityManager->flush();
        $this->logInAs(UserBuilder::anEditor()->build());

        $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-admin-today-card="drafts"]');
        self::assertSelectorCount(1, '[data-admin-today-card]');
        self::assertSelectorNotExists('[data-admin-count]');
        self::assertStringNotContainsString('Секретный Клиент', (string) $this->client->getResponse()->getContent());
        self::assertSame(
            ['Панель', 'Публикации', 'Документация', 'Кейсы'],
            $this->client->getCrawler()->filter('[data-admin-sidebar] [data-admin-menu] a')->each(static fn ($node) => trim($node->text())),
        );
    }

    public function testDatabaseAdministratorSeesEverySection(): void
    {
        $this->logInAs(UserBuilder::anAdmin()->build());

        foreach (['/admin', '/admin/posts', '/admin/docs/pages', '/admin/cases', '/admin/leads', '/admin/settings/bitrix24', '/admin/users'] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseIsSuccessful($path);
        }
        self::assertSelectorCount(7, '[data-admin-sidebar] [data-admin-menu] li');
    }

    /**
     * Роли, которых не хватило. Отказ из-за CSRF-токена ролей не содержит, поэтому отличим от отказа по правам.
     *
     * @return array<mixed>
     */
    private function deniedRoles(string $method, string $path): array
    {
        $this->client->catchExceptions(false);
        try {
            $this->client->request($method, $path);
        } catch (AccessDeniedException $e) {
            return $e->getAttributes();
        } catch (HttpExceptionInterface|NotFound|Conflict) {
            // До контроллера дошли: 404 несуществующей записи или отказ сценария.
        }

        return [];
    }

    private function logInAs(User $user): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($user);
        $entityManager->flush();
        $this->client->loginUser(self::getContainer()->get(AdminUserProvider::class)->loadUserByIdentifier($user->email()), 'admin');
    }
}
