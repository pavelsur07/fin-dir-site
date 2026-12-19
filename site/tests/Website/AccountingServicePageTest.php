<?php

declare(strict_types=1);

namespace App\Tests\Website;

use App\Publication\ValueObject\PostRubric;
use App\Tests\Publication\Builder\PostBuilder;
use App\Tests\Publication\PostTableCleaner;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AccountingServicePageTest extends WebTestCase
{
    use PostTableCleaner;

    private const string PATH = '/services/buhgalterskie-uslugi';

    public function testAccountingPageAndConsultation(): void
    {
        $client = static::createClient();
        self::clearPosts(self::getContainer()->get(EntityManagerInterface::class));
        $client->request('GET', self::PATH);

        self::assertResponseIsSuccessful();
        self::assertTrue($client->getResponse()->isCacheable());
        self::assertFalse($client->getResponse()->headers->has('Set-Cookie'));
        self::assertSelectorCount(1, 'h1');
        self::assertSelectorTextSame('h1', 'Бухгалтерия на аутсорсе');
        self::assertSelectorExists('meta[name="robots"][content="index, follow"]');
        self::assertSelectorExists('link[rel="canonical"][href="https://vashfindir.ru'.self::PATH.'"]');
        self::assertSelectorCount(6, '#service-duties h3');
        self::assertSelectorCount(4, '#service-process ol > li');
        self::assertSelectorNotExists('#accounting-articles');
        self::assertSelectorExists('#lead-form form[action="/lead"][data-vf-form-key="consultation"] input[name="_token"]');
        self::assertSelectorExists('#lead-form input[name="agreement"][required]:not([checked])');

        $client->request('GET', '/sitemap.xml');
        self::assertStringContainsString('<loc>https://vashfindir.ru'.self::PATH.'</loc>', (string) $client->getResponse()->getContent());
    }

    public function testOnlyLatestPublishedAccountingArticlesAppear(): void
    {
        $client = static::createClient();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::clearPosts($em);
        foreach (['old', 'tax', 'tax-two', 'report', 'other', 'draft', 'archive'] as $slug) {
            $rubric = match ($slug) {
                'report' => PostRubric::REPORTING,
                'other' => PostRubric::MARKETPLACES,
                default => PostRubric::TAXES,
            };
            $builder = PostBuilder::aPost()->withSlug($slug)->withRubric($rubric);
            if ('draft' !== $slug) {
                $builder->published();
            }
            if ('archive' === $slug) {
                $builder->archived();
            }
            $em->persist($builder->build());
        }
        $em->flush();

        $crawler = $client->request('GET', self::PATH);
        self::assertSame(['/gazeta/report', '/gazeta/tax-two', '/gazeta/tax'], $crawler->filter('#accounting-articles + ul a')->extract(['href']));
    }
}
