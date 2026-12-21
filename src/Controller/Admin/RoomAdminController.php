<?php

namespace App\Controller\Admin;

use App\Entity\Room;
use App\Form\RoomType;
use App\Repository\ReservationRepository;
use App\Repository\RoomRepository;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/rooms')]
#[IsGranted('ROLE_ADMIN')]
final class RoomAdminController extends AbstractController
{
    #[Route('', name: 'admin_room_index', methods: ['GET'])]
    public function index(
        Request $request,
        RoomRepository $roomRepository,
        PaginatorInterface $paginator,
    ): Response {
        $rooms = $paginator->paginate(
            $roomRepository->queryToutes(),
            $request->query->getInt('page', 1),
            10,
        );

        return $this->render('admin/room/index.html.twig', [
            'rooms' => $rooms,
        ]);
    }

    #[Route('/new', name: 'admin_room_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $room = new Room();
        $form = $this->createForm(RoomType::class, $room);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($room);
            $entityManager->flush();

            $this->addFlash('success', sprintf('La salle « %s » a été créée.', $room->getNom()));

            return $this->redirectToRoute('admin_room_index');
        }

        return $this->render('admin/room/new.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/{id}/edit', name: 'admin_room_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, Room $room, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(RoomType::class, $room);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // $room is already managed by Doctrine: flush() is enough.
            $entityManager->flush();

            $this->addFlash('success', sprintf('La salle « %s » a été modifiée.', $room->getNom()));

            return $this->redirectToRoute('admin_room_index');
        }

        return $this->render('admin/room/edit.html.twig', [
            'room' => $room,
            'form' => $form,
        ]);
    }

    #[Route('/{id}/toggle', name: 'admin_room_toggle', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggle(Request $request, Room $room, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('toggle-room-'.$room->getId(), $request->request->getString('_token'))) {
            $this->addFlash('error', 'Action refusée : jeton de sécurité invalide.');

            return $this->redirectToRoute('admin_room_index');
        }

        $room->setActive(!$room->isActive());
        $entityManager->flush();

        $this->addFlash('success', sprintf(
            'La salle « %s » est maintenant %s.',
            $room->getNom(),
            $room->isActive() ? 'active' : 'désactivée',
        ));

        return $this->redirectToRoute('admin_room_index');
    }

    #[Route('/{id}/delete', name: 'admin_room_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(
        Request $request,
        Room $room,
        EntityManagerInterface $entityManager,
        ReservationRepository $reservationRepository,
    ): Response {
        if (!$this->isCsrfTokenValid('delete-room-'.$room->getId(), $request->request->getString('_token'))) {
            $this->addFlash('error', 'Action refusée : jeton de sécurité invalide.');

            return $this->redirectToRoute('admin_room_index');
        }

        // EF-08: a room with reservation history must never be deleted.
        if ($reservationRepository->count(['room' => $room]) > 0) {
            $this->addFlash('error', sprintf(
                'La salle « %s » a un historique de réservations et ne peut pas être supprimée. Désactivez-la à la place.',
                $room->getNom(),
            ));

            return $this->redirectToRoute('admin_room_index');
        }

        $nom = $room->getNom();
        $entityManager->remove($room);
        $entityManager->flush();

        $this->addFlash('success', sprintf('La salle « %s » a été supprimée.', $nom));

        return $this->redirectToRoute('admin_room_index');
    }
}