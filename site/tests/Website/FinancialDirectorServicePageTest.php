<?php

declare(strict_types=1);

namespace App\Tests\Website;

use App\Tests\Publication\Builder\PostBuilder;
use App\Tests\Publication\PostTableCleaner;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class FinancialDirectorServicePageTest extends WebTestCase
{
    use PostTableCleaner;

    private const string PATH = '/services/finansovyy-direktor-na-autsorsinge';

    public function testPageHasSeoBasicsAndSectionsInOrder(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', self::PATH);

        self::assertResponseIsSuccessful();
        self::assertFalse($client->getResponse()->headers->has('Set-Cookie'));
        self::assertSelectorCount(1, 'h1');
        self::assertSelectorTextContains('h1', 'Финансовый директор на аутсорсинге');
        self::assertPageTitleSame('Финансовый директор на аутсорсинге — Ваш Финдир');
        self::assertSelectorExists('meta[name="description"]');
        self::assertSelectorExists('link[rel="canonical"][href="https://vashfindir.ru'.self::PATH.'"]');
        self::assertSelectorExists('meta[name="robots"][content="index, follow"]');
        self::assertSelectorExists('[data-vf-desktop-navigation] a[href="'.self::PATH.'"][aria-current="page"]');
        self::assertSelectorExists('[data-vf-mobile-navigation] a[href="'.self::PATH.'"][aria-current="page"]');

        self::assertTrue($client->getResponse()->isCacheable());
        self::assertSame(300, $client->getResponse()->getMaxAge());
        self::assertTrue($client->getResponse()->headers->hasCacheControlDirective('public'));
        $headings = $crawler->filter('main h2')->each(static fn ($node): string => str_replace(' ', ' ', $node->text()));
        self::assertSame([
            'Сколько стоит финансовый директор',
            'Чем занимается финансовый директор',
            'Сменится финдир — учёт останется у вас',
            'Как внедряем управленческий учёт',
            'Данные из ваших систем попадают в учёт сами',
            'С чем к нам приходят',
            'Кейсы',
            'Газета: разборы для собственников',
            'Финансовый директор для вашей отрасли',
            'Вопросы и ответы',
            'Другие услуги',
            'Обсудим ваши задачи',
        ], $headings);
    }

    public function testNoPlaceholdersAreVisible(): void
    {
        $client = static::createClient();
        $client->request('GET', self::PATH);

        self::assertSelectorNotExists('#service-founder');
        $text = implode(' ', $client->getCrawler()->filterXPath('//main//text()[not(ancestor::script)]')->each(static fn ($node): string => $node->text('')));
        self::assertStringContainsString('Пример расчёта', $text);
        foreach (['[', ']', 'Пример из практики', 'Отзывы клиентов', 'Бесплатные материалы'] as $stub) {
            self::assertStringNotContainsString($stub, str_replace(' ', ' ', $text));
        }
    }

    public function testCasesSectionShowsFourLatestPublishedCasesFromModule(): void
    {
        $client = static::createClient();
        $client->request('GET', self::PATH);

        // Миграция кладёт в site_test 7 демо-кейсов: берутся 4 самых свежих по дате публикации.
        self::assertSelectorTextContains('#service-cases-title', 'Кейсы');
        self::assertSelectorCount(4, '#service-cases [data-vf-component="case-card"]');
        self::assertSelectorExists('#service-cases a[href="/cases"]');
        self::assertSelectorExists('#service-cases [data-vf-component="case-card"] a[href^="/cases/"]');
        self::assertSelectorTextContains('#service-cases [data-vf-component="case-card"]', 'Подрядчик увидел маржу по каждому объекту');
    }

    public function testLatestArticlesExcludeDraftsAndArchivedPosts(): void
    {
        $client = static::createClient();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::clearPosts($em);
        $em->persist(PostBuilder::aPost()->withSlug('draft')->build());
        $em->persist(PostBuilder::aPost()->withSlug('archive')->published()->archived()->build());
        $em->flush();
        $client->request('GET', self::PATH);
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('#service-articles');

        foreach (['old', 'second', 'third'] as $slug) {
            $em->persist(PostBuilder::aPost()->withSlug($slug)->published()->build());
        }
        $em->persist(PostBuilder::aPost()->withSlug('first')->published('2026-02-01')->build());
        $em->flush();
        $crawler = $client->request('GET', self::PATH);
        self::assertSame(['/gazeta/first', '/gazeta/third', '/gazeta/second'], $crawler->filter('#service-articles + ul a')->extract(['href']));
        self::assertSelectorExists('section[aria-labelledby="service-articles"] a[href="/gazeta"]');
    }

    public function testContentFollowsTheLayoutSpecification(): void
    {
        $client = static::createClient();
        $client->request('GET', self::PATH);

        self::assertSelectorExists('meta[name="description"][content="Финдир на аутсорсе для бизнеса с оборотом от 2 млн ₽ в месяц: управленческий учёт, платёжный календарь, ОПиУ и план роста"]');
        self::assertSelectorCount(6, '#service-duties li');
        self::assertSelectorExists('#service-other a[href="/services/finansovaya-model-ot-professionala"]');
        self::assertSelectorExists('#service-other a[href="/services/buhgalterskie-uslugi"]');
        self::assertSelectorCount(4, '#service-process li');
        self::assertSelectorCount(9, '#service-industries + p + ul li');
        self::assertSelectorNotExists('#service-industries + p + ul a');
        self::assertSelectorTextContains('#service-compare', 'от 180 до 350 тыс. ₽');
        self::assertSelectorTextContains('#service-compare', 'от 67,5 до 150 тыс. ₽');
        self::assertSelectorTextContains('#service-compare', '112,5 тыс. ₽');
        self::assertSelectorTextContains('#service-compare', '62%');
        self::assertSelectorCount(2, '#service-compare [role="img"][aria-label*="до 350"]');
        self::assertSelectorExists('#service-compare [role="img"][aria-label*="от 67,5 до 150"]');
        self::assertSelectorTextContains('section[aria-labelledby="service-hero-title"] a[data-vf-lead-modal-open][href="#lead-form"]', 'Записаться на бесплатный разбор');
        self::assertSelectorTextContains('#service-duties a[data-vf-lead-modal-open][href="#lead-form"]', 'Записаться на разбор');
        self::assertSelectorExists('dialog[data-vf-lead-modal]');
    }

    public function testBreadcrumbsAndStructuredData(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', self::PATH);

        self::assertSelectorExists('nav[aria-label="Хлебные крошки"] a[href="/services"]');

        $types = [];
        foreach ($crawler->filter('script[type="application/ld+json"]') as $node) {
            $documents = json_decode((string) $node->textContent, true);
            self::assertIsArray($documents);
            // BreadcrumbList -- один документ, остальные блоки -- массивы документов.
            foreach (array_is_list($documents) ? $documents : [$documents] as $document) {
                if ('FAQPage' === ($document['@type'] ?? null)) {
                    self::assertSame($crawler->filter('#service-faq summary')->each(static fn ($node): string => $node->text()), array_column($document['mainEntity'], 'name'));
                }
                $types[] = $document['@type'] ?? null;
            }
        }
        foreach (['Service', 'FAQPage', 'BreadcrumbList'] as $expected) {
            self::assertContains($expected, $types);
        }
    }

    public function testFaqHasEightQuestions(): void
    {
        $client = static::createClient();
        $client->request('GET', self::PATH);

        self::assertSelectorCount(8, '#service-faq details');
        self::assertSelectorCount(1, '#service-faq details[open]');
    }

    public function testLeadFormSubmitsWithConsent(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', self::PATH);

        self::assertSelectorCount(1, 'main form[data-vf-lead-form][action="/lead"][data-vf-form-key="excursion"]');
        self::assertSelectorExists('main form input[name="_token"]');
        self::assertSelectorExists('main form input[name="agreement"][required]');
        self::assertSelectorTextContains('#lead-form', 'Обсудим ваши задачи');
        self::assertSelectorExists('#lead-form input[name="contact_type"][value="telegram"]');
        self::assertSelectorExists('#lead-form input[data-vf-contact-input][required]');
        self::assertSelectorTextContains('#lead-form button[type="submit"]', 'Записаться на разбор');
        self::assertSelectorNotExists('#lead-form input[name="agreement"][checked]');
        self::assertSelectorExists('#lead-form a[href="/consent"]');
        self::assertSelectorExists('#lead-form a[href="/privacy"]');
        $form = $crawler->filter('#lead-form form')->form([
            'name' => 'Иван',
            'contact' => '+7 900 123-45-67',
            'answers' => ['role' => 'owner', 'turnover' => '2m_10m'],
            'fill_ms' => '45000',
            'submission_id' => '11111111-1111-4111-8111-111111111111',
            'agreement' => true,
        ]);
        $client->submit($form, serverParameters: ['HTTP_ORIGIN' => 'http://localhost', 'HTTP_ACCEPT' => 'application/json']);
        self::assertResponseStatusCodeSame(201);
    }

    public function testPageIsInSitemapAndTrailingSlashRedirects(): void
    {
        $client = static::createClient();

        $client->request('GET', '/sitemap.xml');
        self::assertStringContainsString('https://vashfindir.ru'.self::PATH.'</loc>', (string) $client->getResponse()->getContent());

        $client->request('GET', self::PATH.'/');
        self::assertResponseRedirects(self::PATH, 301);
    }
}
