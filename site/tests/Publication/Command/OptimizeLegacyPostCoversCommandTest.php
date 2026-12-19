<?php

declare(strict_types=1);

namespace App\Tests\Publication\Command;

use App\Publication\Entity\Post;
use App\Publication\Service\LegacyPostCoverOptimizer;
use App\Publication\ValueObject\PostCover;
use App\Tests\Publication\Builder\PostBuilder;
use App\Tests\Publication\PostTableCleaner;
use App\Tests\Publication\TestPng;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\File\Exception\FileNotFoundException;

final class OptimizeLegacyPostCoversCommandTest extends KernelTestCase
{
    use PostTableCleaner;

    private EntityManagerInterface $entityManager;
    private string $directory;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->directory = (string) self::getContainer()->getParameter('vf.post_cover.dir');
        self::clearPosts($this->entityManager);
        if (!is_dir($this->directory)) {
            mkdir($this->directory, 0755, true);
        }
        $this->clearImages();
    }

    protected function tearDown(): void
    {
        $this->clearImages();
        parent::tearDown();
    }

    public function testDryRunApplyAndRetryPreserveOriginalsAndEditorialData(): void
    {
        $published = $this->persist(PostBuilder::aPost()->withSlug('published')->withCover(str_repeat('a', 32).'.png', 'Иллюстрация')->published()->build());
        $draft = $this->persist(PostBuilder::aPost()->withSlug('draft')->withCover(str_repeat('b', 32).'.png')->build());
        $modern = $this->persist(PostBuilder::aPost()->withSlug('modern')->withCover(str_repeat('c', 32).'.webp')->build());
        $uncovered = $this->persist(PostBuilder::aPost()->withSlug('uncovered')->build());
        $previous = [$published->cover(), $draft->cover()];
        $originals = [];
        foreach ($previous as $cover) {
            self::assertNotNull($cover);
            $this->createPng($cover->file);
            $originals[$cover->file] = hash_file('sha256', $this->directory.'/'.$cover->file);
        }
        $tester = new CommandTester(new Application(self::$kernel ?? throw new \LogicException('Kernel is not booted.'))->find('app:post:optimize-legacy-covers'));
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('Найдено PNG-обложек: 2.', $tester->getDisplay());
        self::assertSame(array_keys($originals), $this->files());
        self::assertEquals($previous[0], $published->cover());
        self::assertEquals($previous[1], $draft->cover());

        $metadata = [$published, $draft];
        $expected = array_map(static fn (Post $post): array => [$post->status(), $post->publishedAt(), $post->updatedAt(), $post->version() + 1], $metadata);
        self::assertSame(Command::SUCCESS, $tester->execute(['--apply' => true]));
        self::assertStringContainsString('Оптимизировано обложек: 2.', $tester->getDisplay());
        $this->entityManager->clear();
        foreach ($metadata as $index => $before) {
            $post = $this->entityManager->find(Post::class, $before->id());
            self::assertNotNull($post);
            self::assertEquals($expected[$index], [$post->status(), $post->publishedAt(), $post->updatedAt(), $post->version()]);
            $cover = $post->cover();
            self::assertNotNull($cover);
            self::assertNotNull($previous[$index]);
            self::assertSame($previous[$index]->alt, $cover->alt);
            self::assertMatchesRegularExpression('/\A[a-f0-9]{32}\.webp\z/', $cover->file);
            foreach (PostCover::variantFiles($cover->file) as $file) {
                self::assertFileExists($this->directory.'/'.$file);
            }
        }
        foreach ($originals as $file => $hash) {
            self::assertSame($hash, hash_file('sha256', $this->directory.'/'.$file));
        }
        self::assertSame($modern->cover()?->file, $this->entityManager->find(Post::class, $modern->id())?->cover()?->file);
        self::assertNull($this->entityManager->find(Post::class, $uncovered->id())?->cover());
        $files = $this->files();
        self::assertCount(10, $files);
        self::assertSame(Command::SUCCESS, $tester->execute(['--apply' => true]));
        self::assertStringContainsString('Оптимизировано обложек: 0.', $tester->getDisplay());
        self::assertSame($files, $this->files());
    }

    public function testMissingPngDoesNotLeavePartialChangesOrFiles(): void
    {
        $firstFile = str_repeat('a', 32).'.png';
        $secondFile = str_repeat('b', 32).'.png';
        $first = $this->persist(PostBuilder::aPost()->withSlug('first')->withCover($firstFile)->build());
        $second = $this->persist(PostBuilder::aPost()->withSlug('second')->withCover($secondFile)->build());
        $this->createPng($firstFile);

        try {
            $this->optimizer()->optimize(true);
            self::fail('Missing PNG must stop the batch.');
        } catch (FileNotFoundException) {
            self::assertSame([$firstFile], $this->files());
            self::assertSame($firstFile, $this->entityManager->find(Post::class, $first->id())?->cover()?->file);
            self::assertSame($secondFile, $this->entityManager->find(Post::class, $second->id())?->cover()?->file);
        }
        // Восстановили исходник — повтор безопасно обрабатывает обе статьи.
        $this->createPng($secondFile);
        self::assertCount(2, $this->optimizer()->optimize(true));
        self::assertCount(10, $this->files());
    }

    public function testConcurrentEditRollsBackWholeBatch(): void
    {
        $firstFile = str_repeat('a', 32).'.png';
        $secondFile = str_repeat('b', 32).'.png';
        $first = $this->persist(PostBuilder::aPost()->withSlug('first')->withCover($firstFile)->build());
        $second = $this->persist(PostBuilder::aPost()->withSlug('second')->withCover($secondFile)->build());
        $this->createPng($firstFile);
        $this->createPng($secondFile);
        $connection = $this->entityManager->getConnection();
        $connection->executeStatement('UPDATE publication_post SET version = version + 1 WHERE id = ?', [$second->id()]);

        try {
            $this->optimizer()->optimize(true);
            self::fail('Concurrent version must stop the batch.');
        } catch (OptimisticLockException) {
            self::assertSame([$firstFile, $secondFile], $this->files());
            self::assertSame($firstFile, $connection->fetchOne('SELECT cover_file FROM publication_post WHERE id = ?', [$first->id()]));
            self::assertSame($secondFile, $connection->fetchOne('SELECT cover_file FROM publication_post WHERE id = ?', [$second->id()]));
        }
    }

    private function optimizer(): LegacyPostCoverOptimizer
    {
        return self::getContainer()->get(LegacyPostCoverOptimizer::class);
    }

    private function persist(Post $post): Post
    {
        $this->entityManager->persist($post);
        $this->entityManager->flush();

        return $post;
    }

    private function createPng(string $file): void
    {
        $source = TestPng::create(1200, 675);
        self::assertTrue(rename($source, $this->directory.'/'.$file));
    }

    /** @return list<string> */
    private function files(): array
    {
        return array_values(array_diff(scandir($this->directory) ?: [], ['.', '..']));
    }

    private function clearImages(): void
    {
        foreach ($this->files() as $file) {
            unlink($this->directory.'/'.$file);
        }
    }
}
