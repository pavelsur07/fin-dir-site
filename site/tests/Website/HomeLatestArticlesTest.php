<?php

declare(strict_types=1);

namespace App\Tests\Website;

use App\Publication\ValueObject\PostRubric;
use App\Tests\Publication\Builder\PostBuilder;
use App\Tests\Publication\PostTableCleaner;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Блок «Газета» на главной: место, карточки, скрытие неполного ряда. */
final class HomeLatestArticlesTest extends WebTestCase
{
    use PostTableCleaner;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::clearPosts($this->entityManager);

        foreach ([1, 2] as $day) {
            $this->entityManager->persist(PostBuilder::aPost()->withSlug('plain-'.$day)->published('2026-01-0'.$day)->build());
        }
        $this->entityManager->persist(PostBuilder::aPost()->withSlug('covered')->withCover(str_repeat('b', 32).'.webp')->published('2025-12-01')->build());
        $this->entityManager->flush();
    }

    public function testBlockStandsBetweenTeamAndFaqWithFourCards(): void
    {
        $this->entityManager->persist(PostBuilder::aPost()->withSlug('marked')->withTitle('Отмеченная статья')->withRubric(PostRubric::TAXES)->shownOnHome()->published('2025-11-09')->build());
        $this->entityManager->flush();

        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertFalse($this->client->getResponse()->headers->has('Set-Cookie'));
        $block = $crawler->filter('section[aria-labelledby="home-team-title"] + #home-gazeta');
        self::assertCount(1, $block);
        self::assertSelectorExists('#home-gazeta + #home-faq');
        self::assertSame(
            ['/gazeta/marked', '/gazeta/covered', '/gazeta/plain-2', '/gazeta/plain-1'],
            $block->filter('li a')->extract(['href']),
        );

        $marked = $block->filter('li')->first();
        self::assertStringContainsString('Налоги · 1 мин чтения', $marked->text());
        self::assertSame('Отмеченная статья', $marked->filter('h3')->text());
        self::assertSame('9 ноября 2025', $marked->filter('time')->text());
        self::assertStringNotContainsString('Анонс статьи.', $block->text());

        // Ряд ровный: у статей без обложки -- заглушка, обложка грузится лениво и с вариантами размера.
        self::assertCount(3, $block->filter('[data-vf-post-cover-placeholder]'));
        self::assertCount(1, $block->filter('img[loading="lazy"][srcset*="480w"]'));
        self::assertSame(['/gazeta'], array_values(array_unique($block->filter('a[data-vf-component="button"]')->extract(['href']))));
    }

    public function testBlockIsHiddenWhenFewerThanFourPublished(): void
    {
        $this->entityManager->persist(PostBuilder::aPost()->withSlug('draft')->shownOnHome()->build());
        $this->entityManager->flush();

        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('#home-gazeta');
    }
}
