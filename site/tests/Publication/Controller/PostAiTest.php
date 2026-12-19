<?php

declare(strict_types=1);

namespace App\Tests\Publication\Controller;

use App\Publication\Adapter\PostAiClient;
use App\Tests\Publication\Builder\PostBuilder;
use App\Tests\Publication\TestPng;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Security\Core\User\UserProviderInterface;

final class PostAiTest extends WebTestCase
{
    private const string BODY = 'Текст черновика для ИИ';
    private const string KEY = '12345678-1234-4234-8234-123456789abc';
    private const string COVER_KEY = '12345678-1234-4234-8234-123456789abd';
    private const string PREP = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    private const string COVER = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
    private KernelBrowser $client;
    private int $id;
    private string $token;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $post = PostBuilder::aPost()->withSlug('post-ai-test')->build();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($post);
        $entityManager->flush();
        $id = $post->id();
        self::assertNotNull($id);
        $this->id = $id;
        $provider = self::getContainer()->get('security.user.provider.concrete.admin_user');
        self::assertInstanceOf(UserProviderInterface::class, $provider);
        $this->client->loginUser($provider->loadUserByIdentifier('admin'), 'admin');
        $crawler = $this->client->request('GET', '/admin/posts/'.$this->id.'/edit');
        $this->token = $crawler->filter('[data-admin-ai]')->attr('data-token') ?? '';
        self::assertNotSame('', $this->token);
    }

    public function testPreparationGenerationAndImageUseSameArticle(): void
    {
        $attempt = ['id' => self::COVER, 'preparation_id' => self::PREP, 'variant' => 1, 'status' => 'succeeded', 'approved_story' => 'Утверждённый новый сюжет', 'alt' => 'Описание изображения', 'created_at' => '2026-12-19T10:00:00Z', 'expires_at' => '2027-01-19T10:00:00Z', 'file_url' => '/api/v1/editorial/covers/'.self::COVER.'/file'];
        $file = TestPng::create(1200, 675);
        $png = (string) file_get_contents($file);
        unlink($file);
        $coverReceipt = $this->receipt('cover');
        $fileResponse = new MockResponse($png, ['response_headers' => ['Content-Type: image/png']]);
        $mock = new MockHttpClient([
            $this->receipt(),
            $this->response($this->preparation()), $this->response([]),
            $this->response($this->preparation()), $this->response([]),
            $coverReceipt,
            $this->response([$attempt]),
            $fileResponse,
        ]);
        $this->useClient($mock);

        $this->post('');
        self::assertResponseStatusCodeSame(202);
        self::assertStringContainsString(self::PREP, $this->content());
        $this->client->request('GET', $this->url());
        self::assertResponseIsSuccessful();
        self::assertStringContainsString(self::PREP, $this->content());
        $this->client->request('GET', $this->url().'/'.self::PREP);
        self::assertResponseIsSuccessful();
        self::assertSame('Первоначальный сюжет', json_decode($this->content(), true, 32, JSON_THROW_ON_ERROR)['result']['image_plot']);
        $this->post('/'.self::PREP.'/covers', ['image_plot' => $attempt['approved_story'], 'key' => self::COVER_KEY]);
        self::assertResponseStatusCodeSame(202);
        $this->client->request('GET', $this->url().'/'.self::PREP.'/covers/'.self::COVER.'/image');
        self::assertResponseIsSuccessful();
        self::assertSame($png, $this->content());
        self::assertResponseHeaderSame('Content-Type', 'image/png');
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertSame(8, $mock->getRequestsCount());
        self::assertSame('https://bot.example.test/api/v1/editorial/preparations/'.self::PREP.'/covers', $coverReceipt->getRequestUrl());
        self::assertSame(['approved_story' => $attempt['approved_story']], json_decode($coverReceipt->getRequestOptions()['body'], true));
        self::assertContains('Idempotency-Key: '.self::COVER_KEY, $coverReceipt->getRequestOptions()['headers']);
        self::assertSame('https://bot.example.test/api/v1/editorial/covers/'.self::COVER.'/file', $fileResponse->getRequestUrl());
    }

    public function testStaleAndForeignPreparationCannotGenerate(): void
    {
        $mock = new MockHttpClient([$this->receipt()]);
        $this->useClient($mock);
        $this->post('');
        self::assertResponseStatusCodeSame(202);
        $this->post('/'.self::PREP.'/covers', ['body' => 'Изменённый текст', 'image_plot' => 'Подтверждённый сюжет', 'key' => self::COVER_KEY]);
        self::assertResponseStatusCodeSame(409);
        $this->post('/'.self::COVER.'/covers', ['image_plot' => 'Подтверждённый сюжет', 'key' => self::COVER_KEY]);
        self::assertResponseStatusCodeSame(404);
        self::assertSame(1, $mock->getRequestsCount());
    }

    public function testSavingArticleWithSamePreparedTextAllowsCoverGeneration(): void
    {
        $mock = new MockHttpClient([
            $this->receipt(),
            $this->response($this->preparation()), $this->response([]),
            $this->response($this->preparation()), $this->response([]),
            $this->receipt('cover'),
        ]);
        $this->useClient($mock);
        $this->post('');
        self::assertResponseStatusCodeSame(202);

        $this->client->request('GET', '/admin/posts/'.$this->id.'/edit');
        $this->client->submitForm('Сохранить', ['post[title]' => 'Новый заголовок', 'post[body]' => self::BODY]);
        self::assertResponseRedirects('/admin/posts/'.$this->id.'/edit');

        // A form from the previous article revision still cannot start a new paid request.
        $this->post('/'.self::PREP.'/covers', ['image_plot' => 'Подтверждённый сюжет', 'key' => self::COVER_KEY]);
        self::assertResponseStatusCodeSame(409);
        $this->post('/'.self::PREP.'/covers', ['image_plot' => 'Подтверждённый сюжет', 'key' => self::COVER_KEY, 'version' => 2]);
        self::assertResponseStatusCodeSame(202);
        self::assertSame(6, $mock->getRequestsCount());
    }

    public function testInputAndCsrfAreCheckedBeforeExternalRequest(): void
    {
        $mock = new MockHttpClient();
        $this->useClient($mock);
        $this->post('', ['body' => str_repeat('я', 100001)]);
        self::assertResponseStatusCodeSame(422);
        $this->post('', ['body' => ' ']);
        self::assertResponseStatusCodeSame(422);
        $this->client->request('POST', $this->url(), ['_token' => 'forged', 'body' => self::BODY, 'key' => self::KEY]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $mock->getRequestsCount());
    }

    public function testLostReceiptCanBeRecoveredUsingStoredCommand(): void
    {
        $requests = [];
        $mock = new MockHttpClient(function (string $method, string $url, array $options) use (&$requests): MockResponse {
            self::assertSame('POST', $method);
            self::assertSame('https://bot.example.test/api/v1/editorial/preparations', $url);
            self::assertContains('Idempotency-Key: '.self::KEY, $options['headers']);
            self::assertContains('X-API-Token: test-token', $options['headers']);
            self::assertSame(['article_id' => (string) $this->id, 'article_version' => 1, 'title' => 'Текущий заголовок', 'body' => self::BODY, 'body_format' => 'markdown', 'rubric' => 'Налоги'], json_decode($options['body'], true));
            $requests[] = $url;

            return 1 === \count($requests) ? new MockResponse('provider error with secret', ['http_code' => 503]) : $this->receipt();
        });
        $this->useClient($mock);
        $this->post('');
        self::assertResponseStatusCodeSame(503);
        self::assertStringNotContainsString('provider error', $this->content());
        $this->client->request('GET', $this->url());
        self::assertResponseIsSuccessful();
        self::assertStringContainsString(self::KEY, $this->content());
        self::assertStringNotContainsString(self::BODY, $this->content());
        // Recovery sends only a command identifier from the client.
        $this->client->request('POST', $this->url().'/retry/'.self::KEY, ['_token' => $this->token]);
        self::assertResponseStatusCodeSame(202);
        self::assertCount(2, $requests);
        $this->post('');
        self::assertResponseStatusCodeSame(202);
        self::assertCount(2, $requests);
        $this->post('', ['body' => 'Изменённый текст с прежним ключом']);
        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('idempotency_conflict', $this->content());
        self::assertCount(2, $requests);
    }

    public function testInvalidSuggestionsAreRejected(): void
    {
        $invalid = $this->preparation();
        $invalid['suggestions']['meta_title'] = str_repeat('a', 71);
        $mock = new MockHttpClient([$this->receipt(), $this->response($invalid), $this->response([])]);
        $this->useClient($mock);
        $this->post('');
        self::assertResponseStatusCodeSame(202);
        $this->client->request('GET', $this->url().'/'.self::PREP);
        self::assertResponseStatusCodeSame(502);
    }

    public function testExpiredPreparationCanStillProvideLateCover(): void
    {
        $attempt = ['id' => self::COVER, 'preparation_id' => self::PREP, 'variant' => 1, 'status' => 'succeeded', 'approved_story' => 'Тестовый сюжет', 'created_at' => '2026-12-19T10:00:00Z', 'expires_at' => '2027-01-19T10:00:00Z', 'file_url' => '/api/v1/editorial/covers/'.self::COVER.'/file'];
        $mock = new MockHttpClient([
            $this->receipt(),
            new MockResponse('', ['http_code' => 410]),
            $this->response([$attempt]),
            $this->response([$attempt]),
            new MockResponse('damaged png', ['response_headers' => ['Content-Type: image/png']]),
        ]);
        $this->useClient($mock);
        $this->post('');
        self::assertResponseStatusCodeSame(202);
        $this->client->request('GET', $this->url().'/'.self::PREP);
        self::assertResponseIsSuccessful();
        $result = json_decode($this->content(), true, 32, JSON_THROW_ON_ERROR);
        self::assertSame('expired', $result['error_code']);
        self::assertSame(self::COVER, $result['generations'][0]['generation_id']);
        $this->client->request('GET', $this->url().'/'.self::PREP.'/covers/'.self::COVER.'/image');
        self::assertResponseStatusCodeSame(502);
    }

    private function useClient(MockHttpClient $http): void
    {
        self::getContainer()->set(PostAiClient::class, new PostAiClient($http, new NullLogger(), 'https://bot.example.test', 'test-token'));
    }

    /** @return array{suggestions: array<string, string>, id: string, article_id: string, article_version: int, body_sha256: string, status: string, created_at: string, expires_at: string} */
    private function preparation(): array
    {
        return [
            'id' => self::PREP, 'article_id' => (string) $this->id, 'article_version' => 1,
            'body_sha256' => hash('sha256', self::BODY), 'status' => 'succeeded',
            'created_at' => '2026-12-19T10:00:00Z', 'expires_at' => '2027-01-19T10:00:00Z',
            'suggestions' => ['meta_title' => 'SEO', 'meta_description' => 'Описание', 'title' => 'Заголовок', 'excerpt' => 'Анонс', 'slug' => 'test-slug', 'cover_story' => 'Первоначальный сюжет'],
        ];
    }

    private function receipt(string $type = 'preparation'): MockResponse
    {
        $id = 'preparation' === $type ? self::PREP : self::COVER;

        return $this->response(['id' => $id, 'resource' => $type, 'status_url' => '/api/v1/editorial/'.$type.'s/'.$id]);
    }

    /** @param array<mixed> $data */
    private function response(array $data): MockResponse
    {
        return new MockResponse(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), ['response_headers' => ['Content-Type: application/json']]);
    }

    private function url(): string
    {
        return '/admin/posts/'.$this->id.'/ai';
    }

    /** @param array<string, string|int> $data */
    private function post(string $path, array $data = []): void
    {
        $this->client->request('POST', $this->url().$path, $data + ['_token' => $this->token, 'key' => self::KEY, 'body' => self::BODY, 'version' => 1, 'title' => 'Текущий заголовок', 'rubric' => 'Налоги']);
    }

    private function content(): string
    {
        $content = $this->client->getResponse()->getContent();
        self::assertIsString($content);

        return $content;
    }
}
