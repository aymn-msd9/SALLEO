<?php

namespace App\DataFixtures;

use App\Entity\Reservation;
use App\Entity\Room;
use App\Entity\User;
use App\Enum\StatutReservation;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixtures extends Fixture
{
    public function __construct(private UserPasswordHasherInterface $hasher)
    {
    }

    public function load(ObjectManager $manager): void
    {
        // ---------- Users (demo accounts, fictional passwords) ----------
        $admin = $this->creerUtilisateur('SALLEO', 'Admin', 'admin@salleo.ma', 'Admin123!', ['ROLE_ADMIN']);
        $user1 = $this->creerUtilisateur('Alaoui', 'Sara', 'sara@salleo.ma', 'User123!');
        $user2 = $this->creerUtilisateur('Bennani', 'Youssef', 'youssef@salleo.ma', 'User123!');

        foreach ([$admin, $user1, $user2] as $utilisateur) {
            $manager->persist($utilisateur);
        }

        // ---------- Rooms: nom, capacité, description, équipements, active ----------
        $donneesSalles = [
            ['Salle A101', 30, 'Salle de cours standard au premier étage.', 'Projecteur, Tableau blanc', true],
            ['Salle A102', 30, 'Salle de cours standard au premier étage.', 'Projecteur, Tableau blanc', true],
            ['Salle A201', 40, 'Grande salle de cours.', 'Projecteur, Tableau blanc, Climatisation', true],
            ['Salle B101', 25, 'Salle de travaux dirigés.', 'Tableau blanc', true],
            ['Salle B102', 25, 'Salle de travaux dirigés.', 'Tableau blanc, Prises multiples', true],
            ['Laboratoire Info 1', 20, 'Laboratoire informatique.', '20 PC, Projecteur, Climatisation', true],
            ['Laboratoire Info 2', 20, 'Laboratoire informatique.', '20 PC, Projecteur, Climatisation', true],
            ['Laboratoire Réseaux', 16, 'Laboratoire réseaux et cybersécurité.', '16 PC, Switchs, Routeurs', true],
            ['Salle de réunion', 12, 'Salle pour réunions et soutenances.', 'Écran, Visioconférence', true],
            ['Amphithéâtre', 150, 'Amphithéâtre pour conférences.', 'Sonorisation, Projecteur, Micro', true],
            ['Salle de projet', 10, 'Espace de travail en groupe.', 'Tableau blanc, Écran', true],
            ['Salle B201 (en travaux)', 30, 'Salle temporairement indisponible.', 'Aucun', false],
        ];

        $salles = [];
        foreach ($donneesSalles as [$nom, $capacite, $description, $equipements, $active]) {
            $salle = (new Room())
                ->setNom($nom)
                ->setCapacite($capacite)
                ->setDescription($description)
                ->setEquipements($equipements)
                ->setActive($active);
            $manager->persist($salle);
            $salles[] = $salle;
        }

        // ---------- Reservations: user, salle, jours à partir d'aujourd'hui, début, fin, statut ----------
        $reservations = [
            // Créneaux adjacents (09:00-10:00 puis 10:00-11:00) : autorisés
            [$user1, $salles[0], 1, '09:00', '10:00', StatutReservation::Acceptee],
            [$user2, $salles[0], 1, '10:00', '11:00', StatutReservation::EnAttente],
            // Une réservation refusée ne bloque pas le créneau
            [$user1, $salles[1], 2, '14:00', '16:00', StatutReservation::EnAttente],
            [$user2, $salles[1], 2, '14:30', '15:30', StatutReservation::Refusee],
            // Une réservation annulée ne bloque pas le créneau
            [$user1, $salles[2], 3, '08:00', '10:00', StatutReservation::Annulee],
            [$user2, $salles[2], 3, '08:30', '09:30', StatutReservation::Acceptee],
            // Réservations acceptées (utiles pour la simulation de paiement)
            [$user1, $salles[3], 5, '10:00', '12:00', StatutReservation::Acceptee],
            [$user1, $salles[0], 7, '15:00', '17:00', StatutReservation::Acceptee],
            [$user2, $salles[4], 4, '13:00', '14:00', StatutReservation::EnAttente],
        ];

        foreach ($reservations as [$utilisateur, $salle, $jours, $debut, $fin, $statut]) {
            $reservation = (new Reservation())
                ->setUser($utilisateur)
                ->setRoom($salle)
                ->setDate((new \DateTimeImmutable('today'))->modify(sprintf('+%d days', $jours)))
                ->setHeureDebut(\DateTimeImmutable::createFromFormat('H:i', $debut))
                ->setHeureFin(\DateTimeImmutable::createFromFormat('H:i', $fin))
                ->setStatut($statut);
            $manager->persist($reservation);
        }

        $manager->flush();
    }

    /**
     * @param list<string> $roles
     */
    private function creerUtilisateur(string $nom, string $prenom, string $email, string $motDePasse, array $roles = []): User
    {
        $utilisateur = (new User())
            ->setNom($nom)
            ->setPrenom($prenom)
            ->setEmail($email)
            ->setRoles($roles);

        // The password is hashed: the plain text is never stored (ENF-01)
        $utilisateur->setPassword($this->hasher->hashPassword($utilisateur, $motDePasse));

        return $utilisateur;
    }
}
