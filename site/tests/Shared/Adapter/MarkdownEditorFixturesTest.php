<?php

declare(strict_types=1);

namespace App\Tests\Shared\Adapter;

use App\Shared\Adapter\MarkdownRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Визуальный редактор нормализует Markdown. "x.saved.md" -- его запись текста "x.md" (её проверяет
 * make admin-editor-check): страница статьи от этого меняться не должна.
 */
final class MarkdownEditorFixturesTest extends TestCase
{
    private const string DIRECTORY = __DIR__.'/../../../assets/editor/test/fixtures';

    /** @return iterable<string, array{string}> */
    public static function fixtures(): iterable
    {
        yield 'статья' => ['article'];
        yield 'вся поддерживаемая разметка' => ['syntax'];
    }

    #[DataProvider('fixtures')]
    public function testSavedMarkdownRendersTheSameArticle(string $name): void
    {
        $source = (string) file_get_contents(self::DIRECTORY.'/'.$name.'.md');
        $saved = (string) file_get_contents(self::DIRECTORY.'/'.$name.'.saved.md');

        self::assertNotSame('', $source);
        $renderer = new MarkdownRenderer();
        self::assertEquals($renderer->renderArticle($source), $renderer->renderArticle($saved));
    }
}
