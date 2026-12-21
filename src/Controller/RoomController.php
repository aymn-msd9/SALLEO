<?php

namespace App\Controller;

use App\Entity\Room;
use App\Repository\RoomRepository;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/rooms')]
final class RoomController extends AbstractController
{
    #[Route('', name: 'app_room_index', methods: ['GET'])]
    public function index(
        Request $request,
        RoomRepository $roomRepository,
        PaginatorInterface $paginator,
    ): Response {
        $rooms = $paginator->paginate(
            $roomRepository->queryActives(),
            $request->query->getInt('page', 1),
            10,
        );

        return $this->render('room/index.html.twig', [
            'rooms' => $rooms,
        ]);
    }

    #[Route('/{id}', name: 'app_room_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Room $room): Response
    {
        // A deactivated room is no longer visible to the public.
        if (!$room->isActive()) {
            throw $this->createNotFoundException();
        }

        return $this->render('room/show.html.twig', [
            'room' => $room,
        ]);
    }
}