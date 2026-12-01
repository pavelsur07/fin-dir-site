<?php

declare(strict_types=1);

namespace App\Tests\Lead\Functional;

use App\Lead\Adapter\TelegramLeadNotifier;
use App\Lead\Entity\Lead;
use App\Lead\ValueObject\LeadStatus;
use App\Tests\Lead\Builder\LeadBuilder;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

final class AdminLeadTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function protectedRoutes(): iterable
    {
        yield 'список' => ['GET', '/admin/leads'];
        yield 'карточка' => ['GET', '/admin/leads/1'];
        yield 'статус' => ['POST', '/admin/leads/1/update'];
        yield 'заметка' => ['POST', '/admin/leads/1/notes'];
        yield 'уведомление' => ['POST', '/admin/leads/1/notify'];
        yield 'передача в CRM' => ['POST', '/admin/leads/1/crm-export'];
        yield 'удаление' => ['POST', '/admin/leads/1/delete'];
    }

    #[DataProvider('protectedRoutes')]
    public function testGuestIsRedirectedToLogin(string $method, string $path): void
    {
        $this->client->request($method, $path);

        self::assertResponseRedirects('/admin/login');
    }

    public function testListFiltersAndSearchesByNormalizedContact(): void
    {
        $this->persist(
            LeadBuilder::aLead()->withSubmissionId('00000000-0000-4000-8000-000000000001')->withName('Иван')->withContact('8 (900) 111-22-33')->build(),
            LeadBuilder::aLead()->withSubmissionId('00000000-0000-4000-8000-000000000002')->withName('Спамер')->withContact('bot@spam.io')->spam()->build(),
        );
        $this->logIn();

        $this->client->request('GET', '/admin/leads?q=%2B7%20900%20111');
        self::assertSelectorTextContains('tbody', 'Иван');
        self::assertSelectorTextNotContains('tbody', 'Спамер');

        // Часть номера в другом формате, в том числе через 8.
        $this->client->request('GET', '/admin/leads?q=111-22');
        self::assertSelectorTextContains('tbody', 'Иван');
        $this->client->request('GET', '/admin/leads?q=8%20900%20111');
        self::assertSelectorTextContains('tbody', 'Иван');

        $this->client->request('GET', '/admin/leads?q=BOT%40SPAM.IO');
        self::assertSelectorTextContains('tbody', 'Спамер');

        $this->client->request('GET', '/admin/leads?status=spam');
        self::assertSelectorTextContains('tbody', 'Спамер');
        self::assertSelectorTextNotContains('tbody', 'Иван');

        $this->client->request('GET', '/admin/leads?status=deleted');
        self::assertResponseStatusCodeSame(400);
    }

    public function testCardShowsLeadAndRelatedByContact(): void
    {
        [$first, $second] = $this->persist(
            LeadBuilder::aLead()->withSubmissionId('00000000-0000-4000-8000-000000000001')->build(),
            LeadBuilder::aLead()->withSubmissionId('00000000-0000-4000-8000-000000000002')->build(),
        );
        $this->logIn();

        $this->client->request('GET', '/admin/leads/'.$second);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Обращение №'.$second);
        self::assertSelectorTextContains('main', '+7 900 123-45-67');
        self::assertSelectorTextContains('main', 'уведомления выключены');
        self::assertSelectorExists('a[href="/admin/leads/'.$first.'"]');
    }

    public function testCardShowsSourceOfLead(): void
    {
        [$id] = $this->persist(LeadBuilder::aLead()->withAttribution([
            'first' => ['channel' => 'cpc', 'source' => 'yandex', 'medium' => 'cpc', 'campaign' => 'brand', 'landing' => '/services', 'click' => ['yclid' => '42']],
            'last' => ['channel' => 'organic', 'referrer' => 'https://ya.ru'],
            'visits' => 3,
        ], '1758600000123456789')->build());
        $this->logIn();

        $this->client->request('GET', '/admin/leads/'.$id);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Первый визит');
        self::assertSelectorTextContains('main', 'реклама, yandex / cpc, brand');
        self::assertSelectorTextContains('main', '/services');
        self::assertSelectorTextContains('main', 'yclid: 42');
        self::assertSelectorTextContains('main', 'Последний значимый визит');
        self::assertSelectorTextContains('main', 'поиск');
        self::assertSelectorTextContains('main', 'Визитов до заявки');
        self::assertSelectorTextContains('main', '1758600000123456789');
    }

    public function testCardOfLeadWithoutSourceStillRenders(): void
    {
        [$id] = $this->persist(LeadBuilder::aLead()->build());
        $this->logIn();

        $this->client->request('GET', '/admin/leads/'.$id);

        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Первый визит', (string) $this->client->getResponse()->getContent());
        self::assertStringNotContainsString('ClientID', (string) $this->client->getResponse()->getContent());
    }

    public function testStatusNextContactAndNoteAreSaved(): void
    {
        [$id] = $this->persist(LeadBuilder::aLead()->build());
        $this->logIn();

        $this->client->request('GET', '/admin/leads/'.$id);
        $this->client->submitForm('Сохранить', ['status' => 'qualified', 'next_contact_at' => '2026-10-01']);
        self::assertResponseRedirects('/admin/leads/'.$id);

        $this->client->request('GET', '/admin/leads/'.$id);
        $this->client->submitForm('Добавить заметку', ['text' => 'Созвонились, ждёт КП']);
        $this->client->followRedirect();

        self::assertSelectorTextContains('main', 'Созвонились, ждёт КП');
        self::assertSelectorExists('input[name="next_contact_at"][value="2026-10-01"]');
        self::assertSame(LeadStatus::QUALIFIED, $this->find($id)?->status());
    }

    public function testStaleVersionShowsMessageInsteadOfOverwriting(): void
    {
        [$id] = $this->persist(LeadBuilder::aLead()->build());
        $this->logIn();
        $crawler = $this->client->request('GET', '/admin/leads/'.$id);
        $stale = $crawler->selectButton('Сохранить')->form();

        $this->client->submitForm('Сохранить', ['status' => 'in_progress']);
        $this->client->submit($stale, ['status' => 'closed']);
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'изменили в другом окне');
        self::assertSame(LeadStatus::IN_PROGRESS, $this->find($id)?->status());
    }

    public function testActionsRequireCsrfToken(): void
    {
        [$id] = $this->persist(LeadBuilder::aLead()->build());
        $this->logIn();

        $this->client->request('POST', '/admin/leads/'.$id.'/delete', ['_token' => 'forged']);

        self::assertResponseStatusCodeSame(403);
        self::assertNotNull($this->find($id));
    }

    public function testDeleteRemovesLeadWithNotes(): void
    {
        $lead = LeadBuilder::aLead()->build();
        $lead->addNote('Заметка', new \DateTimeImmutable('2026-09-02'));
        [$id] = $this->persist($lead);
        $this->logIn();

        $this->client->request('GET', '/admin/leads/'.$id);
        $this->client->submitForm('Удалить обращение', ['reason' => 'subject_request']);

        self::assertResponseRedirects('/admin/leads');
        self::assertNull($this->find($id));
        self::assertSame(0, (int) self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchOne('SELECT COUNT(*) FROM lead_note'));
        // Журнал уничтожения: номер, основание и даты -- без имени, контакта и текста заявки.
        self::assertSame(['subject_request'], $this->erasureReasons($id));
        $columns = array_map(static fn ($column): string => $column->getName(), self::getContainer()->get(EntityManagerInterface::class)->getConnection()->createSchemaManager()->listTableColumns('lead_erasure'));
        sort($columns);
        self::assertSame(['crm_lead_id', 'erased_at', 'id', 'lead_created_at', 'lead_id', 'reason'], $columns);
    }

    /** Основание обязательно; «истёк срок» ставит только команда, а не администратор. */
    #[TestWith([''])]
    #[TestWith(['retention_expired'])]
    #[TestWith(['unknown'])]
    public function testDeleteRequiresManualErasureReason(string $reason): void
    {
        [$id] = $this->persist(LeadBuilder::aLead()->build());
        $this->logIn();
        $crawler = $this->client->request('GET', '/admin/leads/'.$id);
        $token = $crawler->filter('input[name="_token"]')->attr('value');

        $this->client->request('POST', '/admin/leads/'.$id.'/delete', ['_token' => $token, 'reason' => $reason]);

        self::assertResponseStatusCodeSame(400);
        self::assertNotNull($this->find($id));
        self::assertSame([], $this->erasureReasons($id));
    }

    public function testDeleteOfLeadSentToCrmAsksToDeleteCrmCopy(): void
    {
        $lead = LeadBuilder::aLead()->build();
        $lead->markCrmExported(4217, new \DateTimeImmutable('2026-09-01 10:05'));
        [$id] = $this->persist($lead);
        $this->logIn();

        $this->client->request('GET', '/admin/leads/'.$id);
        $this->client->submitForm('Удалить обращение', ['reason' => 'consent_withdrawn']);
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'лид №4217');
        self::assertSame(['consent_withdrawn'], $this->erasureReasons($id));
    }

    public function testResendWithDisabledTelegramExplainsWhy(): void
    {
        [$id] = $this->persist(LeadBuilder::aLead()->build());
        $this->logIn();
        $crawler = $this->client->request('GET', '/admin/leads/'.$id);
        $token = $crawler->filter('input[name="_token"]')->attr('value');

        $this->client->request('POST', '/admin/leads/'.$id.'/notify', ['_token' => $token]);
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'Уведомление не отправлено');
    }

    public function testListRowActionsLiveInDropdownMenu(): void
    {
        [$id] = $this->persist(LeadBuilder::aLead()->build());
        $this->logIn();
        $crawler = $this->client->request('GET', '/admin/leads');

        $cell = $crawler->filter('tbody tr td')->last();
        $toggle = $cell->filter('details > summary[data-admin-menu-toggle]');
        self::assertSame('Действия: обращение №'.$id, $toggle->attr('aria-label'));
        self::assertSame('lead-actions-'.$id, $toggle->attr('aria-controls'));
        self::assertCount(1, $cell->filter('details'));
        self::assertCount(0, $cell->filter('button, a')->reduce(static fn ($node) => null === $node->closest('[data-admin-row-menu]')));

        $menu = $cell->filter('details > #lead-actions-'.$id);
        // Статус меняется прямо в строке, в меню -- редкие действия; уведомление скрыто -- Telegram в тестах выключен.
        self::assertSame(
            ['Открыть', 'Удалить как спам или тест'],
            $menu->filter('a, button')->each(static fn ($node) => trim($node->text())),
        );
        self::assertSame('/admin/leads/'.$id.'?back=/admin/leads', urldecode((string) $menu->filter('a')->attr('href')));
        self::assertCount(1, $menu->filter('form[method="post"] input[name="_token"]'));
    }

    public function testResendItemFollowsNotificationRuleWhenTelegramEnabled(): void
    {
        $notified = LeadBuilder::aLead()->withSubmissionId('00000000-0000-4000-8000-000000000001')->build();
        $notified->markNotified(new \DateTimeImmutable('2026-09-01'));
        [$pending, $sent, $spam] = $this->persist(
            LeadBuilder::aLead()->withSubmissionId('00000000-0000-4000-8000-000000000002')->build(),
            $notified,
            LeadBuilder::aLead()->withSubmissionId('00000000-0000-4000-8000-000000000003')->spam()->build(),
        );
        self::getContainer()->set(TelegramLeadNotifier::class, new TelegramLeadNotifier(
            new MockHttpClient(),
            self::getContainer()->get(UrlGeneratorInterface::class),
            'https://vashfindir.ru',
            'https://mybots.vashfindir.ru/api/leads',
            'test-token',
        ));
        $this->logIn();
        $crawler = $this->client->request('GET', '/admin/leads');

        $items = static fn (int $id): array => $crawler->filter('#lead-actions-'.$id.' button')->each(static fn ($node) => trim($node->text()));
        self::assertContains('Отправить уведомление', $items($pending));
        self::assertNotContains('Отправить уведомление', $items($sent));
        self::assertNotContains('Отправить уведомление', $items($spam));
    }

    public function testListAndCardShowNotificationAndSpamStates(): void
    {
        $notified = LeadBuilder::aLead()->withSubmissionId('20000000-0000-4000-8000-000000000001')->build();
        $notified->markNotified(new \DateTimeImmutable('2026-09-01'));
        [$pendingId, $sentId, $spamId] = $this->persist(
            LeadBuilder::aLead()->withSubmissionId('20000000-0000-4000-8000-000000000002')->build(),
            $notified,
            LeadBuilder::aLead()->withSubmissionId('20000000-0000-4000-8000-000000000003')->spam('unexpected')->build(),
        );
        $this->logIn();

        $crawler = $this->client->request('GET', '/admin/leads');
        self::assertStringContainsString('без уведомления', $crawler->filter('#lead-actions-'.$pendingId)->ancestors()->filter('tr')->text());
        self::assertStringNotContainsString('без уведомления', $crawler->filter('#lead-actions-'.$sentId)->ancestors()->filter('tr')->text());
        self::assertStringNotContainsString('без уведомления', $crawler->filter('#lead-actions-'.$spamId)->ancestors()->filter('tr')->text());
        self::assertSelectorNotExists('button:contains("Отправить уведомление")');

        $this->client->request('GET', '/admin/leads/'.$pendingId);
        self::assertSelectorTextContains('main', 'уведомления выключены');
        $this->client->request('GET', '/admin/leads/'.$sentId);
        self::assertSelectorTextContains('main', 'отправлено');
        $this->client->request('GET', '/admin/leads/'.$spamId);
        self::assertSelectorTextContains('main', 'неизвестная причина');
        self::assertSelectorTextContains('main', 'не отправляется для спама');
    }

    public function testStatusChangeWithoutStatusFilterKeepsPage(): void
    {
        $this->persist(LeadBuilder::aLead()->build());
        $this->logIn();

        $this->client->request('GET', '/admin/leads?form=consultation&page=1');
        $this->client->submitForm('Применить', ['status' => 'in_progress']);

        self::assertResponseRedirects('/admin/leads?form=consultation&page=1');
    }

    public function testStatusChangeFromListKeepsNextContactAndReturnsToFilteredList(): void
    {
        $lead = LeadBuilder::aLead()->build();
        $lead->scheduleNextContact(new \DateTimeImmutable('2026-10-01'), new \DateTimeImmutable('2026-09-01'));
        [$id] = $this->persist($lead);
        $this->logIn();

        $this->client->request('GET', '/admin/leads?status=new&page=1');
        $this->client->submitForm('Применить', ['status' => 'in_progress']);

        // Строка ушла из фильтра «Новое» -- возвращаемся на первую страницу того же фильтра.
        self::assertResponseRedirects('/admin/leads?status=new');
        self::assertSame(LeadStatus::IN_PROGRESS, $this->find($id)?->status());
        self::assertSame('2026-10-01', self::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->fetchOne('SELECT next_contact_at::date FROM lead_lead WHERE id = ?', [$id]));
    }

    public function testStaleStatusChangeFromListShowsMessageOnList(): void
    {
        [$id] = $this->persist(LeadBuilder::aLead()->build());
        $this->logIn();
        $crawler = $this->client->request('GET', '/admin/leads');
        $stale = $crawler->selectButton('Применить')->form(['status' => 'closed']);

        $this->client->submitForm('Применить', ['status' => 'in_progress']);
        $this->client->submit($stale);
        self::assertResponseRedirects('/admin/leads');
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'изменили в другом окне');
        self::assertSame(LeadStatus::IN_PROGRESS, $this->find($id)?->status());
    }

    public function testDeleteFromListReturnsToFilteredList(): void
    {
        [$id] = $this->persist(LeadBuilder::aLead()->build());
        $this->logIn();

        $this->client->request('GET', '/admin/leads?q=%D0%98%D0%B2%D0%B0%D0%BD');
        $this->client->submitForm('Удалить как спам или тест');

        self::assertResponseRedirects('/admin/leads?q=%D0%98%D0%B2%D0%B0%D0%BD');
        self::assertNull($this->find($id));
        self::assertSame(['spam_or_test'], $this->erasureReasons($id));
    }

    public function testResendFromListReturnsToSamePageWithReason(): void
    {
        [$id] = $this->persist(LeadBuilder::aLead()->build());
        $this->logIn();
        $crawler = $this->client->request('GET', '/admin/leads');
        $token = $crawler->filter('input[name="_token"]')->attr('value');

        $this->client->request('POST', '/admin/leads/'.$id.'/notify', ['_token' => $token, 'back' => '/admin/leads?form=diagnostics&page=1']);
        self::assertResponseRedirects('/admin/leads?form=diagnostics&page=1');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Уведомление не отправлено');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function foreignBackUrls(): iterable
    {
        yield 'чужой сайт' => ['https://evil.example/admin/leads'];
        yield 'protocol-relative' => ['//evil.example/admin/leads'];
        yield 'другой раздел' => ['/admin/posts'];
        yield 'похожий путь' => ['/admin/leads/../posts'];
        yield 'перевод строки в конце' => ["/admin/leads\n"];
    }

    #[DataProvider('foreignBackUrls')]
    public function testForeignBackUrlIsIgnored(string $back): void
    {
        [$id] = $this->persist(LeadBuilder::aLead()->build());
        $this->logIn();
        $crawler = $this->client->request('GET', '/admin/leads/'.$id);
        $form = $crawler->selectButton('Сохранить')->form();

        $this->client->request('POST', '/admin/leads/'.$id.'/update', ['back' => $back] + $form->getPhpValues());

        self::assertResponseRedirects('/admin/leads/'.$id);
    }

    public function testForeignBackUrlOnDeleteFallsBackToList(): void
    {
        [$id] = $this->persist(LeadBuilder::aLead()->build());
        $this->logIn();
        $crawler = $this->client->request('GET', '/admin/leads/'.$id);
        $token = $crawler->filter('input[name="_token"]')->attr('value');

        $this->client->request('POST', '/admin/leads/'.$id.'/delete', ['_token' => $token, 'reason' => 'spam_or_test', 'back' => '//evil.example/admin/leads']);

        self::assertResponseRedirects('/admin/leads');
    }

    public function testTabsShowCountsAndDueFilterListsOnlyContactsInWork(): void
    {
        $today = new \DateTimeImmutable('today');
        $scheduled = static function (string $id, string $name, ?\DateTimeImmutable $at, LeadStatus $status = LeadStatus::NEW): Lead {
            $lead = LeadBuilder::aLead()->withSubmissionId('30000000-0000-4000-8000-00000000000'.$id)->withName($name)->build();
            $lead->changeStatus($status, new \DateTimeImmutable('2026-09-01'));
            $lead->scheduleNextContact($at, new \DateTimeImmutable('2026-09-01'));

            return $lead;
        };
        $this->persist(
            $scheduled('1', 'Просроченный', $today->modify('-2 days'), LeadStatus::IN_PROGRESS),
            $scheduled('2', 'Сегодняшний', $today),
            $scheduled('3', 'Завтрашний', $today->modify('+1 day')),
            $scheduled('4', 'Закрытый', $today->modify('-2 days'), LeadStatus::CLOSED),
        );
        $this->logIn();

        $crawler = $this->client->request('GET', '/admin/leads');
        $count = static fn (string $label): string => trim($crawler->filter('[data-admin-filter-tabs] a:contains("'.$label.'") span')->text());
        self::assertSame('4', $count('Все'));
        self::assertSame('2', $count('Связаться сегодня'));
        self::assertSame('2', $count('Новое'));
        self::assertSame('1', $count('Закрыто'));
        self::assertSame('просрочен', trim($crawler->filter('[data-admin-contact-due="overdue"]')->text()));

        $crawler = $this->client->request('GET', '/admin/leads?due=1');
        self::assertSelectorExists('[data-admin-filter-tabs] a[aria-current="true"]:contains("Связаться сегодня")');
        // Самый давний контакт первым; завтрашний и закрытый в выборку не попадают.
        self::assertSame(['Просроченный', 'Сегодняшний'], $crawler->filter('tbody tr td.admin-cell-text > a')->each(static fn ($node) => trim($node->text())));
    }

    public function testContactsLinkToCallMailOrTelegram(): void
    {
        [$phoneId] = $this->persist(
            LeadBuilder::aLead()->withSubmissionId('40000000-0000-4000-8000-000000000001')->withContact('8 (900) 111-22-33')->build(),
            LeadBuilder::aLead()->withSubmissionId('40000000-0000-4000-8000-000000000002')->withContact('Owner@Mail.ru')->build(),
            LeadBuilder::aLead()->withSubmissionId('40000000-0000-4000-8000-000000000003')->withContact('@ivan_petrov')->build(),
            LeadBuilder::aLead()->withSubmissionId('40000000-0000-4000-8000-000000000004')->withContact('пишите в ВК')->build(),
        );
        $this->logIn();

        $crawler = $this->client->request('GET', '/admin/leads');
        self::assertSame(
            ['https://t.me/ivan_petrov', 'mailto:owner@mail.ru', 'tel:+79001112233'],
            $crawler->filter('a[data-admin-contact]')->each(static fn ($node) => (string) $node->attr('href')),
        );
        self::assertSelectorExists('a[data-admin-contact][href^="https://t.me/"][rel="noopener noreferrer"]');

        $this->client->request('GET', '/admin/leads/'.$phoneId);
        self::assertSelectorExists('a[data-admin-contact][href="tel:+79001112233"]');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function cardBackLinks(): iterable
    {
        yield 'список с фильтрами' => ['/admin/leads?status=new&page=2', '/admin/leads?status=new&page=2'];
        yield 'чужой сайт' => ['https://evil.example/admin/leads', '/admin/leads'];
        yield 'другой раздел' => ['/admin/posts', '/admin/leads'];
    }

    #[DataProvider('cardBackLinks')]
    public function testCardReturnsToListWithSameFilters(string $back, string $expected): void
    {
        [$id] = $this->persist(LeadBuilder::aLead()->build());
        $this->logIn();

        $crawler = $this->client->request('GET', '/admin/leads/'.$id.'?back='.rawurlencode($back));

        self::assertSame($expected, $crawler->filter('[data-admin-page-header] > a')->attr('href'));
    }

    public function testDeliveryIssueFilterListsOnlyFailedNonSpam(): void
    {
        $notified = LeadBuilder::aLead()->withSubmissionId('50000000-0000-4000-8000-000000000001')->withName('Уведомлённый')->build();
        $notified->markNotified(new \DateTimeImmutable('2026-09-01'));
        $crmFailed = LeadBuilder::aLead()->withSubmissionId('50000000-0000-4000-8000-000000000002')->withName('СбойCRM')->build();
        $crmFailed->markNotified(new \DateTimeImmutable('2026-09-01'));
        $crmFailed->markCrmExportFailed('timeout');
        $this->persist(
            $notified,
            $crmFailed,
            LeadBuilder::aLead()->withSubmissionId('50000000-0000-4000-8000-000000000003')->withName('Неуведомлённый')->build(),
            LeadBuilder::aLead()->withSubmissionId('50000000-0000-4000-8000-000000000004')->withName('Спамер')->spam()->build(),
        );
        $this->logIn();
        $names = fn (): array => $this->client->getCrawler()->filter('tbody td.admin-cell-text > a')->each(static fn ($node) => trim($node->text()));

        $this->client->request('GET', '/admin/leads?issue=notification');
        self::assertSame(['Неуведомлённый'], $names());
        self::assertSelectorTextContains('[data-admin-active-issue]', 'уведомление не отправлено');

        $this->client->request('GET', '/admin/leads?issue=crm');
        self::assertSame(['СбойCRM'], $names());

        $this->client->request('GET', '/admin/leads?issue=unknown');
        self::assertResponseStatusCodeSame(400);
    }

    public function testUnknownLeadIsNotFound(): void
    {
        $this->logIn();
        $this->client->request('GET', '/admin/leads/999999');

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return list<string>
     */
    private function erasureReasons(int $leadId): array
    {
        /** @var list<string> $reasons */
        $reasons = self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchFirstColumn('SELECT reason FROM lead_erasure WHERE lead_id = ?', [$leadId]);

        return $reasons;
    }

    private function logIn(): void
    {
        $provider = self::getContainer()->get('security.user.provider.concrete.admin_user');
        self::assertInstanceOf(UserProviderInterface::class, $provider);
        $this->client->loginUser($provider->loadUserByIdentifier('admin'), 'admin');
    }

    /**
     * @return list<int>
     */
    private function persist(Lead ...$leads): array
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        foreach ($leads as $lead) {
            $entityManager->persist($lead);
        }
        $entityManager->flush();

        return array_values(array_map(static fn (Lead $lead): int => (int) $lead->id(), $leads));
    }

    private function find(int $id): ?Lead
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        return $entityManager->find(Lead::class, $id);
    }
}
