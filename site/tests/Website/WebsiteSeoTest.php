<?php

declare(strict_types=1);

namespace App\Tests\Website;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class WebsiteSeoTest extends WebTestCase
{
    public function testHomepageRendersSeoMetadata(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, 'h1');
        self::assertSelectorTextSame('h1', 'Финансовый директор для бизнеса');
        self::assertSelectorTextSame('h1 + p.text-accent', 'Настроим управленческий учёт');
        self::assertSelectorCount(1, 'title');
        self::assertSelectorTextContains('title', 'Финансовое управление бизнесом и финдир на аутсорсинге');
        self::assertSelectorExists('meta[name="description"][content*="Управленческий учёт"]');
        self::assertSelectorExists('main #lead-form');
        self::assertSelectorExists('main img[src="/assets/people/pavel-novikov.png"][alt*="Павел Новиков"]');
        self::assertSelectorExists('meta[name="robots"][content="index, follow"]');
        self::assertSelectorExists('link[rel="canonical"][href="https://vashfindir.ru/"]');
        self::assertSelectorExists('link[rel="icon"][type="image/svg+xml"][href="/favicon-v2.svg"]');

        self::assertSelectorExists('meta[property="og:type"][content="website"]');
        self::assertSelectorExists('meta[property="og:site_name"][content="Ваш Финдир"]');
        self::assertSelectorExists('meta[property="og:locale"][content="ru_RU"]');
        self::assertSelectorExists('meta[property="og:title"]');
        self::assertSelectorExists('meta[property="og:description"]');
        self::assertSelectorExists('meta[property="og:url"][content="https://vashfindir.ru/"]');
        self::assertSelectorExists('meta[property="og:image"][content="https://vashfindir.ru/assets/og-image-v2.png"]');
        self::assertSelectorExists('meta[name="twitter:card"][content="summary_large_image"]');

        self::assertSelectorCount(1, 'script[src^="/assets/website/metrika.js?v="][defer]');
        self::assertSelectorCount(1, 'script[src^="/assets/website/bitrix24.js?v="][defer]');
    }

    public function testHomepageJsonLdIsValidAndMatchesPageContent(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        self::assertResponseIsSuccessful();

        $types = [];
        $faqQuestions = [];
        foreach ($crawler->filter('script[type="application/ld+json"]') as $node) {
            $documents = json_decode((string) $node->textContent, true);
            self::assertIsArray($documents, 'JSON-LD должен быть валидным JSON');

            foreach ($documents as $document) {
                self::assertSame('https://schema.org', $document['@context'] ?? null);
                $type = $document['@type'] ?? null;
                self::assertIsString($type);
                $types[] = $type;
                if ('Service' === $type) {
                    self::assertSame('Управленческий учёт и финансовое планирование для бизнеса', $document['serviceType'] ?? null);
                }
                if ('FAQPage' === $type) {
                    $faqQuestions = array_map(static fn (array $question): string => $question['name'], $document['mainEntity'] ?? []);
                }
            }
        }

        foreach (['Organization', 'WebSite', 'Service', 'FAQPage'] as $expectedType) {
            self::assertContains($expectedType, $types);
        }
        // FAQPage допустим только при видимом FAQ: вопросы разметки совпадают с вопросами секции.
        $summaries = $crawler->filter('section[data-vf-section="faq-split"][aria-labelledby="home-faq-title"] details > summary');
        self::assertCount(7, $summaries);
        self::assertSame($faqQuestions, $summaries->each(static fn ($summary): string => trim($summary->text())));
        // Эксклюзивный аккордеон без JS: открыт только первый вопрос.
        self::assertSelectorCount(1, 'section[aria-labelledby="home-faq-title"] details[name="home-faq"][open]');
        self::assertSelectorCount(7, 'section[aria-labelledby="home-faq-title"] details[name="home-faq"]');
    }

    public function testSitemapExcludesNoindexLegalPages(): void
    {
        $client = static::createClient();
        $client->request('GET', '/sitemap.xml');
        self::assertResponseIsSuccessful();
        $xml = simplexml_load_string((string) $client->getResponse()->getContent());
        self::assertNotFalse($xml);
        $urls = [];
        foreach ($xml->url as $url) {
            $urls[] = (string) $url->loc;
        }
        self::assertContains('https://vashfindir.ru/', $urls);
        foreach (['/privacy', '/consent'] as $path) {
            $client->request('GET', $path);
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('meta[name="robots"][content="noindex, follow"]');
            self::assertNotContains('https://vashfindir.ru'.$path, $urls);
        }

        // Заглушки оферты нет: старый адрес временно ведёт на услуги и не попадает в sitemap.
        $client->request('GET', '/offer');
        self::assertResponseRedirects('/services', 302);
        self::assertNotContains('https://vashfindir.ru/offer', $urls);
    }

    public function testSeoStaticFilesExistAndAreConsistent(): void
    {
        $client = self::createClient();
        $client->request('GET', '/robots.txt');
        self::assertResponseIsSuccessful();
        $robots = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Sitemap: https://vashfindir.ru/sitemap.xml', $robots);

        // sitemap генерируется маршрутом (Stage 6): статический файл перекрыл бы его в nginx.
        self::assertFileDoesNotExist($this->projectPath('public/sitemap.xml'));

        self::assertFileExists($this->projectPath('public/favicon-v2.svg'));

        $ogImage = $this->read($this->projectPath('public/assets/og-image-v2.png'));
        self::assertStringStartsWith("\x89PNG\r\n\x1a\n", $ogImage);
        $dimensions = getimagesize($this->projectPath('public/assets/og-image-v2.png'));
        self::assertIsArray($dimensions);
        self::assertSame([1200, 630], [$dimensions[0], $dimensions[1]]);
    }

    private function projectPath(string $relativePath): string
    {
        return dirname(__DIR__, 2).'/'.$relativePath;
    }

    private function read(string $path): string
    {
        $contents = file_get_contents($path);
        self::assertNotFalse($contents, $path);

        return $contents;
    }
}
