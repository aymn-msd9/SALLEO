<?php

namespace App\Controller\Admin;

use App\Repository\ReservationRepository;
use App\Repository\RoomRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\UX\Chartjs\Builder\ChartBuilderInterface;
use Symfony\UX\Chartjs\Model\Chart;

#[Route('/admin')]
#[IsGranted('ROLE_ADMIN')]
final class DashboardController extends AbstractController
{
    #[Route('', name: 'admin_dashboard')]
    public function index(
        ReservationRepository $reservations,
        RoomRepository $rooms,
        ChartBuilderInterface $charts,
    ): Response {
        $mois = new \DateTimeImmutable('first day of this month');
        $totaux = $reservations->totauxParStatut();
        $salles = $rooms->heuresAccepteesParSalle($mois);
        $heures = array_column($salles, 'heures');
        $options = ['locale' => 'fr-FR', 'responsive' => true, 'maintainAspectRatio' => false];

        $statuts = $charts->createChart(Chart::TYPE_DOUGHNUT);
        $statuts->setData([
            'labels' => array_keys($totaux),
            'datasets' => [[
                'label' => 'Réservations',
                'data' => array_values($totaux),
                'backgroundColor' => ['#d9a21b', '#2e8b57', '#c4414f', '#818997'],
            ]],
        ])->setOptions($options + [
            'cutout' => '65%',
            'plugins' => ['legend' => ['display' => false]],
        ]);

        $occupation = $charts->createChart(Chart::TYPE_BAR);
        $occupation->setData([
            'labels' => array_column($salles, 'nom'),
            'datasets' => [[
                'label' => 'Heures acceptées',
                'data' => $heures,
                'backgroundColor' => '#163dcc',
                'borderRadius' => 4,
                'maxBarThickness' => 22,
            ]],
        ])->setOptions($options + [
            'indexAxis' => 'y',
            'plugins' => ['legend' => ['display' => false]],
            'scales' => [
                'x' => ['beginAtZero' => true, 'title' => ['display' => true, 'text' => 'Heures']],
                'y' => ['grid' => ['display' => false], 'ticks' => ['autoSkip' => false]],
            ],
        ]);

        return $this->render('admin/dashboard.html.twig', [
            'mois' => $mois,
            'total' => array_sum($totaux),
            'statuts' => $statuts,
            'occupation' => array_sum($heures) > 0 ? $occupation : null,
            'salles' => $salles,
        ]);
    }
}
