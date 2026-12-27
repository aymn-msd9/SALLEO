<?php

namespace App\Controller;

use App\Entity\Reservation;
use App\Entity\User;
use App\Exception\ReservationException;
use App\Form\ReservationType;
use App\Repository\PaymentRepository;
use App\Repository\ReservationRepository;
use App\Repository\RoomRepository;
use App\Service\ReservationNotifier;
use App\Service\ReservationService;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/reservations')]
#[IsGranted('ROLE_USER')]
final class ReservationController extends AbstractController
{
    /**
     * Personal history: a user only ever sees THEIR reservations (EF-04, CR-09).
     */
    #[Route('', name: 'app_reservation_index', methods: ['GET'])]
    public function index(
        Request $request,
        ReservationRepository $reservationRepository,
        PaymentRepository $payments,
        PaginatorInterface $paginator,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        $reservations = $paginator->paginate(
            $reservationRepository->queryDeLUtilisateur($user),
            $request->query->getInt('page', 1),
            10,
        );

        return $this->render('reservation/index.html.twig', [
            'reservations' => $reservations,
            'paiements' => $payments->derniersStatuts($reservations),
        ]);
    }

    #[Route('/new', name: 'app_reservation_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        ReservationService $reservationService,
        ReservationNotifier $notifier,
        RoomRepository $roomRepository,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        $reservation = new Reservation();

        // Pre-select the room when coming from a room page: /reservations/new?room=3
        $roomId = $request->query->getInt('room');
        if ($roomId > 0) {
            $room = $roomRepository->find($roomId);
            if (null !== $room && $room->isActive()) {
                $reservation->setRoom($room);
            }
        }

        $form = $this->createForm(ReservationType::class, $reservation);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $reservationService->demander($reservation, $user);
                $notifier->notifier($reservation);

                $this->addFlash('success', 'Votre demande a été enregistrée. Elle est en attente de validation par un administrateur.');

                return $this->redirectToRoute('app_reservation_index');
            } catch (ReservationException $exception) {
                // A business rule failed: show the message on the form.
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('reservation/new.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/{id}/cancel', name: 'app_reservation_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancel(
        Request $request,
        Reservation $reservation,
        ReservationService $reservationService,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        // Server-side ownership check: nobody touches another user's reservation.
        if ($reservation->getUser() !== $user) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->isCsrfTokenValid('cancel-reservation-'.$reservation->getId(), $request->request->getString('_token'))) {
            $this->addFlash('error', 'Action refusée : jeton de sécurité invalide.');

            return $this->redirectToRoute('app_reservation_index');
        }

        try {
            $reservationService->annuler($reservation, $user);
            $this->addFlash('success', 'Votre réservation a été annulée.');
        } catch (ReservationException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('app_reservation_index');
    }
}
