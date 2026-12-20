<?php

declare(strict_types=1);

namespace App\User\Form;

use App\User\DTO\PasswordChangeInput;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<PasswordChangeInput>
 */
final class PasswordChangeType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            // trim: false -- пробел по краям часть пароля, иначе при входе он не совпадёт.
            ->add('currentPassword', PasswordType::class, [
                'label' => 'Текущий пароль',
                'empty_data' => '',
                'trim' => false,
                'attr' => ['autocomplete' => 'current-password'],
            ])
            ->add('newPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'invalid_message' => 'Пароли не совпадают.',
                'options' => ['empty_data' => '', 'trim' => false, 'attr' => ['autocomplete' => 'new-password']],
                'first_options' => ['label' => 'Новый пароль', 'help' => 'Не короче 12 символов.'],
                'second_options' => ['label' => 'Новый пароль ещё раз'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => PasswordChangeInput::class]);
    }
}
