<?php

declare(strict_types=1);

namespace App\Tests\Publication\Controller;

use App\Publication\Entity\Post;
use App\Publication\Entity\PostImage;
use App\Publication\ValueObject\PostImageFile;
use App\Tests\Publication\Builder\PostBuilder;
use App\Tests\Publication\PostTableCleaner;
use App\Tests\Publication\TestPng;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Security\Core\User\UserProviderInterface;

final class AdminPostImageTest extends WebTestCase
{
    use PostTableCleaner;

    private const string UNKNOWN = 'ffffffffffffffffffffffffffffffff';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        self::clearPosts($this->entityManager());
        foreach ($this->stored() as $file) {
            unlink($this->directory().'/'.$file);
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function routes(): iterable
    {
        yield 'список' => ['GET', '/admin/posts/1/images'];
        yield 'загрузка' => ['POST', '/admin/posts/1/images'];
        yield 'удаление' => ['POST', '/admin/posts/1/images/'.self::UNKNOWN.'/delete'];
    }

    #[DataProvider('routes')]
    public function testGuestIsRedirectedToLogin(string $method, string $path): void
    {
        $this->client->request($method, $path);

        self::assertResponseRedirects('/admin/login');
    }

    public function testUploadedImageIsShownInDraftPreviewAndPublishedPost(): void
    {
        $this->logIn();
        $post = $this->post('with-image', published: true);
        $image = $this->upload($post);
        self::assertResponseStatusCodeSame(201);
        self::assertSame([1600, 800], [$image['width'], $image['height']]);
        self::assertCount(3, $this->stored());

        $this->client->request('GET', '/admin/posts/'.$post->id().'/images');
        self::assertSame([$image], $this->json()['items']);

        $markdown = '![Отчёт]('.$image['reference'].' "Подпись <b>")';
        $token = $this->client->request('GET', '/admin/posts/'.$post->id().'/edit')->filter('[data-admin-preview-refresh]')->attr('data-token');
        $this->client->request('POST', '/admin/posts/preview-draft', ['_token' => $token, 'body' => $markdown, 'post' => (string) $post->id()]);
        self::assertSelectorExists('figure img[src="'.$image['url'].'"][alt="Отчёт"][srcset*="-480.webp 480w"]');
        self::assertSelectorTextSame('figcaption', 'Подпись <b>');

        // Без номера статьи и с номером другой статьи картинка остаётся описанием.
        $other = $this->post('other');
        foreach (['', (string) $other->id(), '99999999999999999999'] as $owner) {
            $this->client->request('POST', '/admin/posts/preview-draft', ['_token' => $token, 'body' => $markdown, 'post' => $owner]);
            self::assertResponseIsSuccessful();
            self::assertSelectorNotExists('img');
        }

        $this->saveBody($post, $markdown);
        $this->client->request('GET', '/gazeta/with-image');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('figure img[src="'.$image['url'].'"][width="1600"][height="800"][loading="lazy"]');
    }

    public function testUploadRequiresTokenAndImage(): void
    {
        $this->logIn();
        $post = $this->post('invalid');

        $path = TestPng::create(100, 100);
        $this->client->request('POST', '/admin/posts/'.$post->id().'/images', ['_token' => 'wrong'], ['image' => new UploadedFile($path, 'a.png', test: true)]);
        self::assertResponseStatusCodeSame(403);

        $token = $this->token($post);
        $this->client->request('POST', '/admin/posts/'.$post->id().'/images', ['_token' => $token]);
        self::assertResponseStatusCodeSame(422);
        $this->client->request('POST', '/admin/posts/'.$post->id().'/images', ['_token' => $token], ['image' => new UploadedFile(TestPng::notAnImage(), 'a.png', 'image/png', test: true)]);
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('message', $this->json());
        self::assertSame([], $this->stored());
    }

    public function testUsedAndForeignImagesCannotBeDeleted(): void
    {
        $this->logIn();
        $post = $this->post('owner');
        $other = $this->post('stranger');
        $image = $this->upload($post);
        $otherToken = $this->token($other);
        $token = $this->token($post);
        $delete = '/images/'.$image['id'].'/delete';

        $this->client->request('POST', '/admin/posts/'.$other->id().$delete, ['_token' => $otherToken]);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', '/admin/posts/'.$post->id().$delete, ['_token' => $otherToken]);
        self::assertResponseStatusCodeSame(403);

        $this->saveBody($post, '![Отчёт]('.$image['reference'].')');
        $this->client->request('POST', '/admin/posts/'.$post->id().$delete, ['_token' => $token]);
        self::assertResponseStatusCodeSame(409);
        self::assertCount(3, $this->stored());

        $this->saveBody($post, 'Без картинки');
        $this->client->request('POST', '/admin/posts/'.$post->id().$delete, ['_token' => $token]);
        self::assertResponseIsSuccessful();
        self::assertSame([], $this->stored());
        self::assertSame(0, $this->entityManager()->getRepository(PostImage::class)->count([]));
    }

    public function testLimitIsEnforcedWithoutLeavingFiles(): void
    {
        $this->logIn();
        $post = $this->post('full');
        $entityManager = $this->entityManager();
        $post = $entityManager->find(Post::class, $post->id());
        self::assertNotNull($post);
        for ($number = 0; $number < PostImageFile::MAX_PER_POST; ++$number) {
            $entityManager->persist(new PostImage($post, new PostImageFile(\sprintf('%032x', $number), 10, 10), new \DateTimeImmutable('2026-12-20')));
        }
        $entityManager->flush();

        $this->upload($post);
        self::assertResponseStatusCodeSame(409);
        self::assertSame([], $this->stored());
    }

    /** @return array<string, mixed> */
    private function upload(Post $post): array
    {
        $token = $this->token($post);
        $path = TestPng::create(3200, 1600);
        $this->client->request('POST', '/admin/posts/'.$post->id().'/images', ['_token' => $token], ['image' => new UploadedFile($path, 'отчёт.png', 'image/png', test: true)]);

        return $this->json();
    }

    private function token(Post $post): string
    {
        return (string) $this->client->request('GET', '/admin/posts/'.$post->id().'/edit')->filter('[data-editor-images]')->attr('data-token');
    }

    private function post(string $slug, bool $published = false): Post
    {
        $builder = PostBuilder::aPost()->withSlug($slug);
        $post = ($published ? $builder->published() : $builder)->build();
        $this->entityManager()->persist($post);
        $this->entityManager()->flush();

        return $post;
    }

    private function saveBody(Post $post, string $body): void
    {
        $this->entityManager()->getConnection()->update('publication_post', ['body' => $body], ['id' => $post->id()]);
        $this->entityManager()->clear();
    }

    /** @return array<string, mixed> */
    private function json(): array
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($data);

        return $data;
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function directory(): string
    {
        return (string) self::getContainer()->getParameter('vf.post_cover.dir');
    }

    /** @return list<string> */
    private function stored(): array
    {
        return is_dir($this->directory()) ? array_values(array_diff(scandir($this->directory()) ?: [], ['.', '..'])) : [];
    }

    private function logIn(): void
    {
        $provider = self::getContainer()->get('security.user.provider.concrete.admin_user');
        self::assertInstanceOf(UserProviderInterface::class, $provider);
        $this->client->loginUser($provider->loadUserByIdentifier('admin'), 'admin');
    }
}
