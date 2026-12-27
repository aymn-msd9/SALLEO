<?php

namespace App\Controller\Admin;

use App\Entity\Reservation;
use App\Exception\ReservationException;
use App\Repository\PaymentRepository;
use App\Repository\ReservationRepository;
use App\Service\ReservationNotifier;
use App\Service\ReservationService;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/reservations')]
#[IsGranted('ROLE_ADMIN')]
final class ReservationAdminController extends AbstractController
{
    #[Route('', name: 'admin_reservation_index', methods: ['GET'])]
    public function index(
        Request $request,
        ReservationRepository $repository,
        PaymentRepository $payments,
        PaginatorInterface $paginator,
    ): Response {
        $reservations = $paginator->paginate($repository->queryToutes(), $request->query->getInt('page', 1), 10);

        return $this->render('admin/reservation/index.html.twig', [
            'reservations' => $reservations,
            'paiements' => $payments->derniersStatuts($reservations),
        ]);
    }

    #[Route('/{id}/{decision}', name: 'admin_reservation_decision', requirements: ['id' => '\d+', 'decision' => 'accepter|refuser'], methods: ['POST'])]
    public function decision(
        Request $request,
        Reservation $reservation,
        string $decision,
        ReservationService $service,
        ReservationNotifier $notifier,
    ): Response {
        if (!$this->isCsrfTokenValid($decision.'-'.$reservation->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton de sécurité invalide.');
        }

        try {
            if ('accepter' === $decision) {
                $service->accepter($reservation);
                $this->addFlash('success', 'Réservation acceptée.');
            } else {
                $service->refuser($reservation);
                $this->addFlash('success', 'Réservation refusée.');
            }
            $notifier->notifier($reservation);
        } catch (ReservationException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('admin_reservation_index', ['page' => max(1, $request->query->getInt('page', 1))]);
    }
}
