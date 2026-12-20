<?php

declare(strict_types=1);

namespace App\User\Controller\Admin;

use App\User\DTO\PasswordChangeInput;
use App\User\Exception\CurrentPasswordIsWrong;
use App\User\Exception\PasswordWasNotChanged;
use App\User\Form\PasswordChangeType;
use App\User\Security\AdminPrincipal;
use App\User\Security\AdminUserProvider;
use App\User\Service\PasswordChanger;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Смена собственного пароля: по желанию и обязательная после входа с временным. */
#[IsGranted('ROLE_EDITOR')]
final class PasswordController extends AbstractController
{
    #[Route('/admin/password', name: 'admin_password', methods: ['GET', 'POST'])]
    public function __invoke(Request $request, PasswordChanger $changer, AdminUserProvider $users, Security $security): Response
    {
        $user = $this->getUser();
        if (!$user instanceof AdminPrincipal) {
            // Пароль запасного admin хранится в окружении, из админки он не меняется.
            throw $this->createNotFoundException();
        }

        $input = new PasswordChangeInput();
        $form = $this->createForm(PasswordChangeType::class, $input);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $changer->change($user->id, $input);
                // Остальные сессии закроются из-за нового хеша, а текущую продолжаем с новым id:
                // иначе скопированная cookie пережила бы смену пароля. login() сам id не меняет,
                // если пользователь тот же (SessionStrategyListener).
                $security->login($users->refreshUser($user), 'form_login', 'admin');
                $request->getSession()->migrate(true);
                $this->addFlash('success', 'Пароль изменён.');

                return $this->redirectToRoute('admin_dashboard');
            } catch (CurrentPasswordIsWrong) {
                $form->get('currentPassword')->addError(new FormError('Текущий пароль указан неверно.'));
            } catch (PasswordWasNotChanged) {
                $form->get('newPassword')->get('first')->addError(new FormError('Новый пароль должен отличаться от текущего.'));
            }
        }

        return $this->render('admin/users/password.html.twig', ['form' => $form, 'forced' => $user->mustChangePassword]);
    }
}
