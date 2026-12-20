<?php

declare(strict_types=1);

namespace App\Publication\Exception;

/** Загруженный файл -- не изображение, повреждён или выходит за лимиты. */
final class PostImageInvalid extends \RuntimeException
{
}
