<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\UserService;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/users')]
#[IsGranted('ROLE_ADMIN')]
final class UserAdminController extends AbstractController
{
    #[Route('', name: 'admin_user_index', methods: ['GET'])]
    public function index(Request $request, UserRepository $users, PaginatorInterface $paginator): Response
    {
        $page = max(1, $request->query->getInt('page', 1));
        $rows = $paginator->paginate($users->queryTous(), $page, 10, ['distinct' => false]);
        if ($page > 1 && 0 === count($rows)) {
            return $this->redirectToRoute('admin_user_index', ['page' => max(1, ceil($rows->getTotalItemCount() / 10))]);
        }

        return $this->render('admin/user/index.html.twig', ['users' => $rows]);
    }

    #[Route('/{id}/{action}', name: 'admin_user_action', requirements: ['id' => '\d+', 'action' => 'promouvoir|retrograder|supprimer'], methods: ['POST'])]
    public function action(int $id, string $action, Request $request, #[CurrentUser] User $admin, UserService $service): Response
    {
        if (!$this->isCsrfTokenValid('user-'.$action.'-'.$id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton de sécurité invalide.');
        }

        try {
            $service->gerer($admin, $id, $action);
            $this->addFlash('success', match ($action) {
                'promouvoir' => 'Droits d’administration accordés.',
                'retrograder' => 'Droits d’administration retirés.',
                'supprimer' => 'Compte supprimé.',
            });
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_user_index', ['page' => max(1, $request->query->getInt('page', 1))]);
    }
}
