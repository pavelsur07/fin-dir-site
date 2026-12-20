<?php

declare(strict_types=1);

namespace App\Shared\Adapter;

use League\CommonMark\Node\Block\AbstractBlock;

/** Картинка отдельным абзацем: <figure> с необязательной подписью. */
final class MarkdownFigure extends AbstractBlock
{
    public function __construct(public readonly string $caption)
    {
        parent::__construct();
    }
}
