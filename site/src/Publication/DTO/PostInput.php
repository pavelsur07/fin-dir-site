<?php

declare(strict_types=1);

namespace App\Publication\DTO;

use App\Publication\Query\PostEditData\PostEditData;
use App\Publication\ValueObject\PostCover;
use App\Publication\ValueObject\PostCoverCrop;
use App\Publication\ValueObject\PostRubric;
use App\Publication\ValueObject\PostSlug;
use App\Publication\ValueObject\PostTitle;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Вход формы создания/редактирования статьи. Не Entity: форма не пишет в модель напрямую.
 */
final class PostInput
{
    #[Assert\NotBlank]
    #[Assert\Length(max: PostTitle::MAX_LENGTH)]
    public string $title = '';

    /** Пусто -- slug генерируется из заголовка. */
    #[Assert\Length(max: PostSlug::MAX_LENGTH)]
    #[Assert\Regex(pattern: PostSlug::PATTERN, message: 'Только латиница в нижнем регистре, цифры и дефисы.')]
    public ?string $slug = null;

    #[Assert\Length(max: 300)]
    public ?string $excerpt = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 100000)]
    public string $body = '';

    #[Assert\Length(max: 70)]
    public ?string $metaTitle = null;

    #[Assert\Length(max: 170)]
    public ?string $metaDescription = null;

    /** Свой заголовок формы вопроса под статьёй. Пусто -- общий заголовок. */
    #[Assert\Length(max: 120)]
    public ?string $formTitle = null;

    /** Рубрика из фиксированного списка; пусто -- статья без рубрики. */
    public ?PostRubric $rubric = null;

    /** Отметка для блока «Газета» на главной. */
    public bool $showOnHome = false;

    /** Новая обложка. Ограничения проверяются до декодирования. */
    #[Assert\Image(
        maxSize: PostCover::MAX_SIZE,
        mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
        minWidth: PostCover::HEIGHT,
        minHeight: PostCover::HEIGHT,
        maxWidth: PostCover::MAX_SIDE,
        maxHeight: PostCover::MAX_SIDE,
        maxPixels: PostCover::MAX_PIXELS,
        maxSizeMessage: 'Файл больше 12 МБ.',
        mimeTypesMessage: 'Нужен файл JPEG, PNG или WebP.',
        minWidthMessage: 'Слишком маленькое изображение. Нужен кадр не менее 1200 × 675 px.',
        minHeightMessage: 'Слишком маленькое изображение. Нужен кадр не менее 1200 × 675 px.',
        maxWidthMessage: 'Изображение должно быть не шире 8192 px.',
        maxHeightMessage: 'Изображение должно быть не выше 8192 px.',
        maxPixelsMessage: 'Изображение должно быть не больше 16 мегапикселей.',
    )]
    public ?UploadedFile $coverUpload = null;

    #[Assert\NotBlank(message: 'Выберите кадр заново.')]
    #[Assert\Regex(pattern: PostCoverCrop::PATTERN, message: 'Некорректное положение кадра. Выберите кадр заново.')]
    public string $coverCrop = PostCoverCrop::CENTER;

    #[Assert\Length(max: PostCover::ALT_MAX_LENGTH)]
    public ?string $coverAlt = null;

    /** Снять текущую обложку. Если выбран новый файл, он заменяет обложку и флажок не важен. */
    public bool $removeCover = false;

    /** Текущий файл обложки из базы: не поле формы, нужен для проверки alt. */
    public ?string $currentCoverFile = null;

    /** Версия, с которой открыли форму: ловит одновременное редактирование. */
    public ?int $version = null;

    public static function fromEditData(PostEditData $data): self
    {
        $input = new self();
        $input->title = $data->title;
        $input->slug = $data->slug;
        $input->excerpt = $data->excerpt;
        $input->body = $data->body;
        $input->metaTitle = $data->metaTitle;
        $input->metaDescription = $data->metaDescription;
        $input->formTitle = $data->formTitle;
        $input->rubric = $data->rubric;
        $input->showOnHome = $data->showOnHome;
        $input->version = $data->version;
        $input->currentCoverFile = $data->cover?->file;
        $input->coverAlt = $data->cover?->alt;

        return $input;
    }

    /** Обложка после сохранения останется -- значит, нужен alt. */
    public function keepsCover(): bool
    {
        return null !== $this->coverUpload || (null !== $this->currentCoverFile && !$this->removeCover);
    }

    #[Assert\Callback]
    public function validateCoverAlt(ExecutionContextInterface $context): void
    {
        if ($this->keepsCover() && '' === trim((string) $this->coverAlt)) {
            $context->buildViolation('Опишите, что на обложке: текст нужен экранным дикторам.')
                ->atPath('coverAlt')
                ->addViolation();
        }
    }
}
