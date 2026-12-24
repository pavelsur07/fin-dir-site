<?php

declare(strict_types=1);

namespace App\Tests\Website;

use App\Website\Query\FinancialAccountingPageQuery;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

final class FinancialAccountingServicePageTest extends WebTestCase
{
    private const string PATH = '/services/finansovyy-uchet';

    public function testIndexablePageAndSitemap(): void
    {
        $client = static::createClient();
        $client->request('GET', self::PATH);
        $response = $client->getResponse();

        self::assertResponseIsSuccessful();
        self::assertFalse($response->headers->has('Set-Cookie'));
        self::assertTrue($response->headers->hasCacheControlDirective('public'));
        self::assertSame(300, $response->getMaxAge());
        self::assertTrue($response->isCacheable());
        self::assertSelectorCount(1, 'h1');
        self::assertSelectorTextSame('h1', 'Финансовый сервис');
        self::assertPageTitleSame('Программа финансового и управленческого учета бизнеса - Ваш Финдир');
        self::assertSelectorExists('meta[name="robots"][content="index, follow"]');
        self::assertSelectorExists('link[rel="canonical"][href="https://vashfindir.ru'.self::PATH.'"]');

        $client->request('GET', '/sitemap.xml');
        self::assertStringContainsString('<loc>https://vashfindir.ru'.self::PATH.'</loc>', (string) $client->getResponse()->getContent());
    }

    public function testTrialBookingReportsAndPricing(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', self::PATH);
        self::assertSelectorCount(4, 'main a[href="https://app.vashfindir.ru/register"]');
        self::assertSelectorCount(2, 'main a[data-vf-lead-modal-open][href="#lead-form"]');
        self::assertSelectorExists('#lead-modal');
        self::assertSelectorExists('#lead-form form[action="/lead"][method="post"][data-vf-form-key="consultation"]');
        self::assertSelectorExists('#lead-form input[name="agreement"][required]:not([checked])');
        self::assertSelectorExists('#reports-panel-1 img[src*="profit-by-segment-v1"]');
        self::assertSelectorExists('#reports-panel-2 img[src*="payment-calendar-v1"]');
        self::assertSelectorCount(2, 'main [role="tab"]');
        self::assertSelectorCount(3, '#service-cases [data-vf-component="case-card"]');
        self::assertSame(['Старт', 'База', 'Профессионал'], $crawler->filter('#price h3')->extract(['_text']));
        self::assertSame(['4 970 ₽', '14 970 ₽', '23 750 ₽'], $crawler->filter('#price strong')->extract(['_text']));
        $main = $crawler->filter('main');
        foreach ($main->filter('script') as $script) {
            $script->parentNode?->removeChild($script);
        }
        $text = str_replace("\u{00A0}", ' ', $main->text());
        foreach (['API', 'НДС', 'PRO-показатели', 'Сделки', 'Можно добавить', 'хранятся', 'данные в России', '[', ']'] as $hidden) {
            self::assertStringNotContainsString($hidden, $text);
        }
    }

    public function testSchemaMatchesVisibleQuestions(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', self::PATH);
        $schema = [];
        foreach ($crawler->filter('script[type="application/ld+json"]') as $script) {
            $data = json_decode((string) $script->textContent, true, flags: JSON_THROW_ON_ERROR);
            foreach (array_is_list($data) ? $data : [$data] as $item) {
                $schema[$item['@type']] = $item;
            }
        }

        self::assertSame('Финансовый сервис', $schema['Service']['name']);
        self::assertSame('https://vashfindir.ru'.self::PATH, $schema['Service']['url']);
        $questions = $schema['FAQPage']['mainEntity'];
        self::assertCount(5, $questions);
        self::assertSame(array_column($questions, 'name'), $crawler->filter('#service-faq summary')->each(static fn (Crawler $node): string => $node->text()));
        self::assertSame(array_column(array_column($questions, 'acceptedAnswer'), 'text'), $crawler->filter('#service-faq details p')->extract(['_text']));
        self::assertStringContainsString('4 970 до 23 750', $questions[4]['acceptedAnswer']['text']);
    }

    public function testConfirmedFeaturesAndStorageCanBePublished(): void
    {
        $client = static::createClient();
        $container = self::getContainer();
        $pricing = $container->getParameter('vf_service_pricing');
        $pricing['show_addons'] = true;
        $pricing['plans']['start']['price'] = 5500;
        $pricing['features'] = array_map(static fn (array $feature): array => ['confirmed' => true] + $feature, $pricing['features']);
        $query = new FinancialAccountingPageQuery($pricing, $container->getParameter('vf_service_faq'), true, 'https://example.org/register');
        $container->set(FinancialAccountingPageQuery::class, $query);
        $crawler = $client->request('GET', self::PATH);
        self::assertResponseIsSuccessful();
        self::assertCount(4, $crawler->filter('main a[href="https://example.org/register"]'));
        self::assertCount(2, $crawler->filter('#price h4:contains("Можно добавить")'));
        self::assertCount(6, $crawler->filter('#service-faq details'));
        foreach (['2 500 запросов', '50 000 запросов', '200 000 запросов', 'Учёт НДС', 'PRO-показатели', 'Сделки', 'Данные хранятся на серверах в России', 'Где хранятся данные?', '5 500 до 23 750'] as $visible) {
            self::assertStringContainsString($visible, $crawler->filter('main')->text());
        }
    }
}
