<?php

declare(strict_types=1);

namespace App\User\Controller\Admin;

use App\User\DTO\UserInput;
use App\User\Exception\UserEmailAlreadyTaken;
use App\User\Form\UserType;
use App\User\Service\UserSaver;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class UserCreateController extends AbstractController
{
    #[Route('/admin/users/new', name: 'admin_user_new', methods: ['GET', 'POST'])]
    #[Cache(noStore: true)]
    public function __invoke(Request $request, UserSaver $saver): Response
    {
        $input = new UserInput();
        $form = $this->createForm(UserType::class, $input);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                // Без redirect: иначе пароль пришлось бы хранить открытым в сессии.
                return $this->render('admin/users/password_issued.html.twig', ['title' => 'Пользователь создан', 'issued' => $saver->create($input)]);
            } catch (UserEmailAlreadyTaken) {
                $form->get('email')->addError(new FormError('Пользователь с таким email уже есть.'));
            }
        }

        return $this->render('admin/users/form.html.twig', ['form' => $form, 'user' => null]);
    }
}
