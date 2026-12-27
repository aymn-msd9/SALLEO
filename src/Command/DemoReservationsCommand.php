<?php

namespace App\Command;

use App\Enum\StatutReservation;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:demo:reservations', description: 'Préparer les réservations de la soutenance du 8 janvier 2027.')]
final class DemoReservationsCommand extends Command
{
    private const CRENEAUX = [
        ['2027-01-08', '09:00', '11:00', 'Salle A101', 'sara@salleo.ma'],
        ['2027-01-08', '11:00', '12:00', 'Salle A101', 'youssef@salleo.ma'],
        ['2027-01-08', '13:00', '16:00', 'Laboratoire Info 1', 'sara@salleo.ma'],
        ['2027-01-08', '16:00', '17:30', 'Salle A102', 'youssef@salleo.ma'],
        ['2027-01-11', '09:00', '11:00', 'Salle de projet', 'sara@salleo.ma'],
        ['2027-01-12', '14:00', '16:00', 'Laboratoire Info 1', 'youssef@salleo.ma'],
    ];

    public function __construct(
        private readonly Connection $db,
        #[Autowire('%kernel.environment%')] private readonly string $environment,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Afficher les ajouts sans écrire en base.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!in_array($this->environment, ['dev', 'test'], true)) {
            $output->writeln('<error>Commande réservée aux environnements dev et test.</error>');

            return self::FAILURE;
        }

        $simulation = $input->getOption('dry-run');
        $output->writeln(sprintf('%s | %s', $simulation ? 'Simulation' : 'Insertion', $this->db->getDatabase()));
        $lignes = $this->db->transactional(function () use ($simulation): array {
            $lignes = [];
            // En écriture, verrouiller la salle avant de relire ses créneaux, comme ReservationService.
            $lock = $simulation ? '' : ' FOR UPDATE';
            foreach (self::CRENEAUX as [$date, $debut, $fin, $salle, $email]) {
                $libelle = "$date | $debut - $fin | $salle | $email";
                $salles = $this->db->fetchAllAssociative('SELECT id, active FROM rooms WHERE nom = ?'.$lock, [$salle]);
                $user = $this->db->fetchOne('SELECT id FROM users WHERE email = ?', [$email]);
                if (1 !== count($salles) || !$salles[0]['active'] || false === $user) {
                    $lignes[] = "Ignoré | $libelle | salle indisponible ou ambiguë, ou compte absent";
                    continue;
                }

                $room = $salles[0]['id'];
                $existantes = $this->db->fetchAllAssociative(
                    'SELECT user_id, statut, heure_debut, heure_fin FROM reservations
                     WHERE room_id = ? AND date = ? AND heure_debut < ? AND heure_fin > ?'.$lock,
                    [$room, $date, $fin, $debut],
                );
                foreach ($existantes as $r) {
                    // Ne pas recréer une demande identique, même annulée après la démonstration.
                    $identique = $r['user_id'] === $user && $r['heure_debut'] === $debut.':00' && $r['heure_fin'] === $fin.':00';
                    if ($identique || StatutReservation::from($r['statut'])->estBloquant()) {
                        $lignes[] = "Ignoré | $libelle | réservation existante";
                        continue 2;
                    }
                }

                $statut = StatutReservation::Acceptee->value;
                if (!$simulation) {
                    $this->db->insert('reservations', [
                        'room_id' => $room, 'user_id' => $user, 'date' => $date,
                        'heure_debut' => $debut, 'heure_fin' => $fin, 'statut' => $statut,
                        'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
                    ]);
                }
                $lignes[] = ($simulation ? 'À ajouter' : 'Ajoutée')." | $libelle | $statut";
            }

            return $lignes;
        });
        $output->writeln($lignes);

        return self::SUCCESS;
    }
}
