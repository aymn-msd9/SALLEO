<?php

namespace App\Service;

use App\Entity\Reservation;
use App\Enum\StatutReservation;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

final class ReservationNotifier
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
    ) {
    }

    // Called only after the reservation transaction has committed.
    public function notifier(Reservation $reservation): void
    {
        $statut = $reservation->getStatut();
        if (StatutReservation::Annulee === $statut) {
            return;
        }

        try {
            [$template, $sujet] = match ($statut) {
                StatutReservation::EnAttente => ['demande', 'Demande de réservation enregistrée'],
                StatutReservation::Acceptee => ['acceptee', 'Réservation acceptée'],
                StatutReservation::Refusee => ['refusee', 'Réservation refusée'],
            };
            $message = (new TemplatedEmail())
                ->from(new Address('no-reply@salleo.test', 'SALLEO'))
                ->to($reservation->getUser()->getEmail())
                ->subject('SALLEO — '.$sujet)
                ->htmlTemplate('emails/'.$template.'.html.twig')
                ->textTemplate('emails/reservation.txt.twig')
                ->context(['reservation' => $reservation, 'sujet' => $sujet]);

            $this->mailer->send($message);
        } catch (\Throwable $error) {
            // SMTP exceptions can contain credentials, recipient addresses or server responses.
            $this->logger->error('Échec de notification de réservation.', [
                'reservation_id' => $reservation->getId(),
                'statut' => $statut->value,
                'erreur' => $error::class,
            ]);
        }
    }
}
