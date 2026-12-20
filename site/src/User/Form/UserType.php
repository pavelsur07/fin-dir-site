<?php

declare(strict_types=1);

namespace App\User\Form;

use App\User\DTO\UserInput;
use App\User\ValueObject\UserRole;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * @extends AbstractType<UserInput>
 */
final class UserType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'Имя', 'empty_data' => '', 'attr' => ['autocomplete' => 'off']])
            ->add('email', EmailType::class, [
                'label' => 'Email',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'off'],
                'help' => 'Логин для входа. Писем сайт не отправляет.',
            ])
            ->add('role', EnumType::class, [
                'label' => 'Роль',
                'class' => UserRole::class,
                'choice_label' => static fn (UserRole $role): string => $role->label(),
                'placeholder' => 'Выберите роль',
                'invalid_message' => 'Выберите роль.',
                'help' => 'Редактор работает с публикациями, документацией и кейсами. Обращения, настройки и пользователи доступны только администратору.',
            ])
            ->add('version', HiddenType::class, [
                // На редактировании версия обязательна: без неё не поймать параллельную правку.
                'constraints' => $options['is_edit'] ? [new NotNull(message: 'Форма устарела. Обновите страницу.')] : [],
            ]);

        // Скрытое поле приходит строкой, а в DTO версия -- int.
        $builder->get('version')->addModelTransformer(new CallbackTransformer(
            static fn (?int $version): ?string => null === $version ? null : (string) $version,
            static fn (?string $version): ?int => null === $version || '' === $version ? null : (int) $version,
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => UserInput::class, 'is_edit' => false]);
        $resolver->setAllowedTypes('is_edit', 'bool');
    }
}
