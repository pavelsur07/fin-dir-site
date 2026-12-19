<?php

declare(strict_types=1);

namespace App\Tests\Website;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class FinancialModelServicePageTest extends WebTestCase
{
    private const string PATH = '/services/finansovaya-model-ot-professionala';

    /** @return iterable<string, array{string, string}> */
    public static function stubPages(): iterable
    {
        yield 'financial accounting' => ['/services/finansovyy-uchet', 'Сервис финансового учета'];
    }

    #[DataProvider('stubPages')]
    public function testStubPageHasOnlyHeaderAndIsHiddenFromSearch(string $path, string $title): void
    {
        $client = static::createClient();
        $client->request('GET', $path);

        self::assertResponseIsSuccessful();
        self::assertFalse($client->getResponse()->headers->has('Set-Cookie'));
        self::assertSelectorCount(1, 'h1');
        self::assertSelectorTextContains('h1', $title);
        self::assertSelectorExists('main section p');
        self::assertTrue($client->getResponse()->isCacheable());
        self::assertPageTitleSame($title.' — Ваш Финдир');
        self::assertSelectorExists('link[rel="canonical"][href="https://vashfindir.ru'.$path.'"]');
        // Без контента: закрыта от индексации, секций и форм нет.
        self::assertSelectorExists('meta[name="robots"][content="noindex, follow"]');
        self::assertSelectorCount(1, 'main section');
        self::assertSelectorNotExists('main form');
        self::assertSelectorExists('nav[aria-label="Хлебные крошки"] a[href="/services"]');
    }

    public function testPageIsIndexableCacheableAndHasSections(): void
    {
        $client = static::createClient();
        $client->request('GET', self::PATH);

        self::assertResponseIsSuccessful();
        self::assertFalse($client->getResponse()->headers->has('Set-Cookie'));
        self::assertTrue($client->getResponse()->isCacheable());
        self::assertSelectorCount(1, 'h1');
        self::assertSelectorTextSame('h1', 'Разработка финансовой модели бизнеса');
        self::assertPageTitleSame('Разработка финансовой модели бизнеса — Ваш Финдир');
        self::assertSelectorExists('meta[name="robots"][content="index, follow"]');
        self::assertSelectorExists('link[rel="canonical"][href="https://vashfindir.ru'.self::PATH.'"]');
        self::assertSelectorExists('nav[aria-label="Хлебные крошки"] a[href="/services"]');

        self::assertSame([
            'На какие вопросы отвечает модель',
            'Из чего состоит финансовая модель',
            'Что входит в услугу',
            'Этапы работы',
            'Кто делает модели',
            'Результаты клиентов',
            'Вопросы и ответы',
            'Другие услуги',
            'Обсудим вашу финансовую модель',
        ], $client->getCrawler()->filter('main h2')->extract(['_text']));
        self::assertSelectorTextNotContains('section[data-vf-section="hero"]', 'Финансовый директор на аутсорсинге');
        self::assertSelectorTextContains('[data-vf-section="trust-strip"]', '500+ финансовых моделей');
        self::assertSelectorTextContains('[data-vf-section="trust-strip"]', '230+ компаний');
        self::assertSelectorExists('main a[href="#finmodel-team"]');
        self::assertSelectorCount(4, '#finmodel-team img');
        self::assertSelectorCount(3, '#finmodel-benefits dt');
        self::assertSelectorCount(3, '#finmodel-structure dd');
        self::assertSelectorCount(4, '#finmodel-included h3');
        self::assertSelectorCount(3, '#finmodel-process ol > li strong:contains("На выходе:")');
        self::assertSelectorExists('#finmodel-services a[href="/services/finansovyy-uchet"]');
        self::assertSelectorExists('#finmodel-faq a[href="#lead-form"][data-vf-lead-modal-open]');
        self::assertSelectorCount(6, 'details[name="finmodel-faq"]');
        self::assertSelectorExists('main a[href="/services/finansovyy-direktor-na-autsorsinge"]');
        // Кнопка первого экрана открывает окно записи, без JS ведёт к форме.
        self::assertSelectorExists('section[data-vf-section="hero"] a[href="#lead-form"][data-vf-lead-modal-open]');

        self::assertSelectorExists('#lead-form form[action="/lead"][data-vf-form-key="consultation"] input[name="_token"]');
    }

    public function testConsultationFormSubmitsWithConsent(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', self::PATH);
        self::assertSelectorExists('#lead-form input[name="agreement"][required]:not([checked])');
        $form = $crawler->filter('#lead-form button[type="submit"]')->form([
            'name' => 'Иван',
            'contact' => '+7 900 123-45-67',
            'agreement' => true,
        ]);
        $client->submit($form, serverParameters: ['HTTP_ORIGIN' => 'http://localhost', 'HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(201);
    }

    public function testNoMockupStubsAreVisible(): void
    {
        $client = static::createClient();
        $client->request('GET', self::PATH);

        $main = $client->getCrawler()->filter('main');
        foreach ($main->filter('script') as $script) {
            $script->parentNode?->removeChild($script);
        }
        $text = $main->text();
        // Заглушки макета вида «[N]+ моделей», «Срок: [уточнить]»; квадратные скобки JSON-LD сюда не относятся.
        self::assertStringNotContainsString('[', $text);
        self::assertStringNotContainsString(']', $text);
        self::assertStringNotContainsString('Почему с нами', $text);
        self::assertStringNotContainsString('Срок:', $text);
        self::assertStringNotContainsString('Заглушк', $text);
    }

    public function testJsonLdHasServiceAndFaqPage(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', self::PATH);

        $types = [];
        $faq = null;
        foreach ($crawler->filter('script[type="application/ld+json"]') as $script) {
            $data = json_decode((string) $script->textContent, true, flags: JSON_THROW_ON_ERROR);
            foreach (array_is_list($data) ? $data : [$data] as $item) {
                $types[] = $item['@type'];
                if ('FAQPage' === $item['@type']) {
                    $faq = $item;
                }
            }
        }

        self::assertContains('Service', $types);
        self::assertNotNull($faq);
        self::assertCount(6, $faq['mainEntity']);
        self::assertSame('Чем финансовая модель отличается от бюджета?', $faq['mainEntity'][0]['name']);

        $answers = array_column(array_column($faq['mainEntity'], 'acceptedAnswer'), 'text');
        self::assertSame($answers, $crawler->filter('#finmodel-faq details p')->extract(['_text']));
        self::assertSame('Срок зависит от того, насколько готов учёт, сколько у бизнеса направлений и сколько сценариев нужно посчитать. Точный срок называем после первой встречи, когда увидим ваши данные.', $answers[1]);
        self::assertSame('Стоимость считаем под задачу. Она зависит от того, сколько у бизнеса направлений и товарных групп, насколько готов учёт, сколько сценариев нужно и для кого модель — для себя или для банка и инвестора. Цену называем после первой встречи, встреча бесплатная.', $answers[5]);
    }

    public function testCasesSectionShowsPublishedCases(): void
    {
        $client = static::createClient();
        $client->request('GET', self::PATH);

        // Миграция кладёт в site_test демо-кейсы: секция показывает 3 свежих опубликованных.
        self::assertSelectorTextContains('#finmodel-cases-title', 'Результаты клиентов');
        self::assertSelectorCount(3, '#finmodel-cases [data-vf-component="case-card"]');
    }

    public function testPageIsInSitemapAndInServicesMenuOnly(): void
    {
        $client = static::createClient();

        $client->request('GET', '/');
        // Не пункт верхнего уровня шапки, а пункт меню «Услуги».
        foreach (['[data-vf-desktop-navigation]', '[data-vf-mobile-navigation]'] as $menu) {
            self::assertSelectorNotExists($menu.' > ul > li > a[href="'.self::PATH.'"]');
            self::assertSelectorCount(1, $menu.' [data-vf-disclosure] + * a[href="'.self::PATH.'"]');
        }

        $client->request('GET', '/sitemap.xml');
        self::assertStringContainsString('<loc>https://vashfindir.ru'.self::PATH.'</loc>', (string) $client->getResponse()->getContent());
    }

    /** @return iterable<string, array{string}> */
    public static function servicePages(): iterable
    {
        yield 'financial model' => [self::PATH];
        yield 'accounting' => ['/services/buhgalterskie-uslugi'];
        yield 'financial accounting' => ['/services/finansovyy-uchet'];
    }

    #[DataProvider('servicePages')]
    public function testServicesPageLinksToThePage(string $path): void
    {
        $client = static::createClient();
        $client->request('GET', '/services');

        self::assertSelectorExists('main a[href="'.$path.'"]');
    }
}
