<?php

declare(strict_types=1);

namespace App\User\Controller\Admin;

use App\User\Exception\LastAdministrator;
use App\User\Service\UserAccessChanger;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class UserAccessController extends AbstractController
{
    #[Route('/admin/users/{id}/disable', name: 'admin_user_disable', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function disable(int $id, Request $request, UserAccessChanger $changer): Response
    {
        $this->checkToken($request);

        try {
            $changer->disable($id);
            $this->addFlash('success', 'Доступ отключён.');
        } catch (LastAdministrator) {
            $this->addFlash('error', 'Это единственный активный администратор. Сначала назначьте другого.');
        }

        return $this->redirectToRoute('admin_user_list');
    }

    #[Route('/admin/users/{id}/enable', name: 'admin_user_enable', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function enable(int $id, Request $request, UserAccessChanger $changer): Response
    {
        $this->checkToken($request);
        $changer->enable($id);
        $this->addFlash('success', 'Доступ включён.');

        return $this->redirectToRoute('admin_user_list');
    }

    #[Route('/admin/users/{id}/reset-password', name: 'admin_user_reset_password', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[Cache(noStore: true)]
    public function resetPassword(int $id, Request $request, UserAccessChanger $changer): Response
    {
        $this->checkToken($request);

        // Без redirect: иначе пароль пришлось бы хранить открытым в сессии.
        return $this->render('admin/users/password_issued.html.twig', ['title' => 'Новый временный пароль', 'issued' => $changer->resetPassword($id)]);
    }

    private function checkToken(Request $request): void
    {
        // Не #[IsCsrfTokenValid]: его исключение firewall превращает в редирект на логин вместо 403.
        if (!$this->isCsrfTokenValid('user-access', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }
}
