<?php

declare(strict_types=1);

namespace App\User\Controller\Admin;

use App\User\Query\AdminUserList\AdminUserListQuery;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class UserListController extends AbstractController
{
    #[Route('/admin/users', name: 'admin_user_list', methods: ['GET'])]
    public function __invoke(AdminUserListQuery $query): Response
    {
        return $this->render('admin/users/list.html.twig', ['users' => $query->all()]);
    }
}
