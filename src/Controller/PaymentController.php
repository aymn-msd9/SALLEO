<?php

namespace App\Controller;

use App\Entity\Payment;
use App\Entity\Reservation;
use App\Entity\User;
use App\Enum\ModePaiement;
use App\Enum\StatutPaiement;
use App\Repository\PaymentRepository;
use App\Service\PaymentService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/reservations')]
#[IsGranted('ROLE_USER')]
final class PaymentController extends AbstractController
{
    public function __construct(private readonly PaymentService $service)
    {
    }

    #[Route('/{id<\d+>}', name: 'app_reservation_show', methods: ['GET'])]
    public function show(Reservation $reservation, PaymentRepository $payments): Response
    {
        $this->verifierProprietaire($reservation);

        return $this->render('payment/show.html.twig', [
            'reservation' => $reservation,
            'montant' => $this->service->montant($reservation),
            'motif' => $this->service->indisponibilite($reservation),
            'historique' => $payments->findBy(['reservation' => $reservation], ['id' => 'DESC']),
        ]);
    }

    #[Route('/{id<\d+>}/paiement', name: 'app_payment', methods: ['GET', 'POST'])]
    public function simulate(Reservation $reservation, Request $request, #[CurrentUser] User $user): Response
    {
        $this->verifierProprietaire($reservation);
        $id = $reservation->getId();
        if ($request->isMethod('GET')) {
            if (null !== $this->service->indisponibilite($reservation)) {
                return $this->redirectToRoute('app_reservation_show', ['id' => $id]);
            }

            return $this->render('payment/simulate.html.twig', [
                'reservation' => $reservation,
                'montant' => $this->service->montant($reservation),
                'modes' => ModePaiement::cases(),
                'reference' => bin2hex(random_bytes(16)),
            ]);
        }

        $reference = $request->request->getString('reference');
        if (!preg_match('/^[a-f0-9]{32}$/D', $reference)
            || !$this->isCsrfTokenValid("payment-$id-$reference", $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton de sécurité invalide.');
        }

        $mode = ModePaiement::tryFrom($request->request->getString('mode'));
        $resultat = match ($request->request->getString('action')) {
            'confirmer' => StatutPaiement::Reussi,
            'echouer' => StatutPaiement::Echoue,
            'annuler' => StatutPaiement::Annule,
            default => null,
        };
        if (!$mode || !$resultat) {
            $this->addFlash('error', 'Mode ou action de simulation invalide.');

            return $this->redirectToRoute('app_payment', ['id' => $id]);
        }

        try {
            $payment = $this->service->simuler($reservation, $user, $reference, $mode, $resultat);
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('app_reservation_show', ['id' => $id]);
        }

        return $this->redirectToRoute('app_payment_result', ['id' => $payment->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/paiements/{id<\d+>}', name: 'app_payment_result', methods: ['GET'])]
    public function result(Payment $payment): Response
    {
        $reservation = $payment->getReservation();
        $this->verifierProprietaire($reservation);

        return $this->render('payment/result.html.twig', [
            'reservation' => $reservation,
            'payment' => $payment,
            'reessayer' => null === $this->service->indisponibilite($reservation),
        ]);
    }

    private function verifierProprietaire(Reservation $reservation): void
    {
        if ($reservation->getUser() !== $this->getUser()) {
            throw $this->createAccessDeniedException();
        }
    }
}
