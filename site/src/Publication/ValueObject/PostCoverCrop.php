<?php

declare(strict_types=1);

namespace App\Publication\ValueObject;

/** Положение кадра по свободному пространству и доля допустимого приближения (0–100). */
final readonly class PostCoverCrop
{
    public const string CENTER = '50,50,0';
    public const string PATTERN = '/\A(?:100|[0-9]{1,2}),(?:100|[0-9]{1,2}),(?:100|[0-9]{1,2})\z/';

    public function __construct(private string $position)
    {
        if (1 !== preg_match(self::PATTERN, $position)) {
            throw new \InvalidArgumentException('Invalid post cover crop.');
        }
    }

    /** @return array{x:int,y:int,width:int,height:int} */
    public function rectangle(int $width, int $height): array
    {
        [$horizontal, $vertical, $zoom] = array_map('intval', explode(',', $this->position));
        $maxUnits = min(intdiv($width, 16), intdiv($height, 9));
        $minUnits = intdiv(PostCover::WIDTH, 16);
        if ($maxUnits < $minUnits) {
            throw new \InvalidArgumentException('Image is smaller than the minimum crop.');
        }
        $units = (int) round($maxUnits - ($maxUnits - $minUnits) * $zoom / 100);
        $cropWidth = $units * 16;
        $cropHeight = $units * 9;

        return [
            'x' => (int) round(($width - $cropWidth) * $horizontal / 100),
            'y' => (int) round(($height - $cropHeight) * $vertical / 100),
            'width' => $cropWidth,
            'height' => $cropHeight,
        ];
    }
}
