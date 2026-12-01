<?php

declare(strict_types=1);

namespace App\Tests\Admin;

use App\Lead\ValueObject\LeadStatus;
use App\Tests\Documentation\Builder\DocPageBuilder;
use App\Tests\Documentation\Builder\DocSectionBuilder;
use App\Tests\Lead\Builder\LeadBuilder;
use App\Tests\Publication\Builder\PostBuilder;
use App\Tests\Publication\PostTableCleaner;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\User\UserProviderInterface;

final class AdminDashboardTest extends WebTestCase
{
    use PostTableCleaner;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // Data-миграция кладёт в site_test статью post-1: счётчикам нужна пустая таблица.
        self::clearPosts(self::getContainer()->get(EntityManagerInterface::class));
    }

    public function testGuestIsRedirectedToLogin(): void
    {
        $this->client->request('GET', '/admin');

        self::assertResponseRedirects('/admin/login');
    }

    public function testShowsWhatNeedsActionAndLinksToFilteredLists(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $inWork = LeadBuilder::aLead()->withSubmissionId('60000000-0000-4000-8000-000000000001')->withName('Просроченный')->createdAt('2026-09-01 10:00:00')->build();
        $inWork->changeStatus(LeadStatus::IN_PROGRESS, new \DateTimeImmutable('2026-09-01'));
        $inWork->scheduleNextContact(new \DateTimeImmutable('yesterday'), new \DateTimeImmutable('2026-09-01'));
        $section = DocSectionBuilder::aSection('dashboard-section');
        foreach ([
            $inWork,
            LeadBuilder::aLead()->withSubmissionId('60000000-0000-4000-8000-000000000002')->withName('Новый')->createdAt('2026-09-02 10:00:00')->build(),
            PostBuilder::aPost()->withSlug('dashboard-draft')->build(),
            PostBuilder::aPost()->withSlug('dashboard-published')->published()->build(),
            $section,
            DocPageBuilder::aPage($section, 'dashboard-doc-draft'),
            DocPageBuilder::aPage($section, 'dashboard-doc-published', published: true, position: 1),
        ] as $entity) {
            $entityManager->persist($entity);
        }
        $entityManager->flush();
        $this->logIn();

        $crawler = $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        $card = static fn (string $name) => $crawler->filter('[data-admin-today-card="'.$name.'"]');
        self::assertSame('/admin/leads?status=new', $card('new-leads')->attr('href'));
        self::assertStringStartsWith('1', trim($card('new-leads')->text()));
        self::assertSame('/admin/leads?due=1', $card('due-leads')->attr('href'));
        self::assertStringStartsWith('1', trim($card('due-leads')->text()));
        // Telegram и Битрикс24 в тестах не настроены: сбоем это не считается.
        self::assertStringContainsString('Обе интеграции выключены', $card('delivery')->text());
        self::assertSame(
            ['1 — статьи «Газеты»', '1 — страницы документации'],
            $card('drafts')->filter('a')->each(static fn ($node) => trim(preg_replace('/\s+/u', ' ', $node->text()) ?? '')),
        );
        self::assertSame(['/admin/posts?status=draft', '/admin/docs/pages?status=draft'], $card('drafts')->filter('a')->each(static fn ($node) => $node->attr('href')));
        // Последние обращения -- новые сверху, просроченный контакт отмечен.
        self::assertSame(['Новый', 'Просроченный'], $crawler->filter('tbody td.admin-cell-text > a')->each(static fn ($node) => trim($node->text())));
        self::assertSelectorTextContains('tbody', 'просрочен');
    }

    public function testEmptyDashboardHasNoLatestLeads(): void
    {
        $this->logIn();

        $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-admin-empty]', 'Обращений пока нет');
    }

    private function logIn(): void
    {
        $provider = self::getContainer()->get('security.user.provider.concrete.admin_user');
        self::assertInstanceOf(UserProviderInterface::class, $provider);
        $this->client->loginUser($provider->loadUserByIdentifier('admin'), 'admin');
    }
}
