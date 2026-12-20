<?php

declare(strict_types=1);

namespace App\User\Controller\Admin;

use App\User\DTO\UserInput;
use App\User\Exception\LastAdministrator;
use App\User\Exception\UserEmailAlreadyTaken;
use App\User\Exception\UserWasModified;
use App\User\Form\UserType;
use App\User\Query\UserEditData\UserEditDataQuery;
use App\User\Service\UserSaver;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class UserEditController extends AbstractController
{
    #[Route('/admin/users/{id}/edit', name: 'admin_user_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function __invoke(int $id, Request $request, UserEditDataQuery $query, UserSaver $saver): Response
    {
        $user = $query->get($id);
        $form = $this->createForm(UserType::class, UserInput::fromEditData($user), ['is_edit' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var UserInput $input */
            $input = $form->getData();

            // После ошибки транзакции EntityManager закрыт: в catch-ветках только рендер.
            try {
                $saver->edit($id, $input);
                $this->addFlash('success', 'Изменения сохранены.');

                return $this->redirectToRoute('admin_user_list');
            } catch (UserEmailAlreadyTaken) {
                $form->get('email')->addError(new FormError('Пользователь с таким email уже есть.'));
            } catch (LastAdministrator) {
                $form->get('role')->addError(new FormError('Это единственный активный администратор. Сначала назначьте другого.'));
            } catch (UserWasModified) {
                $form->addError(new FormError('Пользователя изменили в другом окне. Обновите страницу и повторите правку.'));
            }
        }

        return $this->render('admin/users/form.html.twig', ['form' => $form, 'user' => $user]);
    }
}
