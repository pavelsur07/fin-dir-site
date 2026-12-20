<?php

declare(strict_types=1);

namespace App\Tests\Admin;

use App\Bitrix24\Entity\Bitrix24Connection;
use App\Tests\ClientCase\Builder\ClientCaseBuilder;
use App\Tests\Lead\Builder\LeadBuilder;
use App\Tests\Publication\Builder\PostBuilder;
use App\Tests\User\Builder\UserBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Рендерит реальные страницы с тестовыми данными; DAMA откатывает записи. */
final class AdminBrowserFixturesTest extends WebTestCase
{
    public function testAdminPagesRenderWithLongValuesAndAllRowActions(): void
    {
        $client = static::createClient();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $post = PostBuilder::aPost()->withSlug('browser-long-post')->withTitle(str_repeat('ЗаголовокБезПробелов', 10))->build();
        $case = ClientCaseBuilder::aCase()->withSlug('browser-long-case')->withTitle(str_repeat('ЗаголовокБезПробелов', 10))->build();
        $lead = LeadBuilder::aLead()->withSubmissionId('00000000-0000-4000-8000-000000000099')->withContact(str_repeat('a', 120).'@example.test')->build();
        $admin = UserBuilder::anAdmin()->build();
        foreach ([
            $post, $case, $lead,
            PostBuilder::aPost()->withSlug('browser-second-post')->published()->build(),
            ClientCaseBuilder::aCase()->withSlug('browser-second-case')->published()->build(),
            LeadBuilder::aLead()->withSubmissionId('00000000-0000-4000-8000-000000000100')->build(),
            $admin, UserBuilder::anEditor()->withName(str_repeat('ИмяБезПробелов', 8))->withTemporaryPassword()->build(),
        ] as $entity) {
            $entityManager->persist($entity);
        }
        // Подключённый Битрикс24 с ошибкой проверки: на экране все блоки сразу.
        $connection = new Bitrix24Connection('stored-ciphertext', 'company-with-a-very-long-portal-name.bitrix24.ru', 'company-with-a-very-long-portal-name.bitrix24.ru/rest/1/…abcd/', new \DateTimeImmutable('2026-11-22 10:00'));
        $connection->recordCheck('insufficient_scope', new \DateTimeImmutable('2026-11-22 10:05'));
        $entityManager->persist($connection);
        $entityManager->flush();

        $pages = ['login' => '/admin/login'];
        $this->capture($client, $pages);
        $client->submitForm('Войти', ['_username' => $admin->email(), '_password' => UserBuilder::PASSWORD]);
        self::assertResponseRedirects('/admin');
        $this->capture($client, [
            'dashboard' => '/admin',
            'posts' => '/admin/posts',
            'cases' => '/admin/cases',
            'leads' => '/admin/leads',
            'post-form' => '/admin/posts/'.$post->id().'/edit',
            'case-form' => '/admin/cases/'.$case->id().'/edit',
            'lead-card' => '/admin/leads/'.$lead->id(),
            'settings-bitrix24' => '/admin/settings/bitrix24',
            'users' => '/admin/users',
            'user-form' => '/admin/users/new',
            'password' => '/admin/password',
        ]);
    }

    /** @param array<string, string> $pages */
    private function capture(\Symfony\Bundle\FrameworkBundle\KernelBrowser $client, array $pages): void
    {
        $directory = getenv('ADMIN_BROWSER_FIXTURES');
        foreach ($pages as $name => $path) {
            $client->request('GET', $path);
            self::assertResponseIsSuccessful();
            self::assertSelectorCount(1, 'h1');
            self::assertSelectorNotExists('script[src^="/assets/website/"], link[rel="stylesheet"][href^="/assets/website/"]');
            if (false !== $directory && '' !== $directory) {
                if (!is_dir($directory)) {
                    mkdir($directory, 0775, true);
                }
                $html = $client->getResponse()->getContent();
                self::assertIsString($html);
                self::assertSame(strlen($html), file_put_contents($directory.'/'.$name.'.html', $html));
            }
        }
    }
}
