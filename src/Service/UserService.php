<?php

namespace App\Service;

use App\Entity\User;
use App\Repository\ReservationRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;

final class UserService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserRepository $users,
        private readonly ReservationRepository $reservations,
    ) {
    }

    public function gerer(User $admin, int $id, string $action): void
    {
        $acteur = $admin->getId();
        if ($acteur === $id) {
            throw new \DomainException('Vous ne pouvez pas modifier votre propre compte ici.');
        }

        $this->em->getConnection()->transactional(function () use ($acteur, $id, $action): void {
            // Lock in ID order even for two admins acting on each other. A distinct
            // administrator must still exist and stay locked until commit.
            $ids = [$acteur, $id];
            sort($ids, SORT_NUMERIC);
            foreach ($ids as $key) {
                $comptes[$key] = $this->users->verrouiller($key);
            }
            if (!in_array('ROLE_ADMIN', $comptes[$acteur]?->getRoles() ?? [], true)) {
                throw new \DomainException('Vous ne disposez plus des droits d’administration.');
            }
            $cible = $comptes[$id] ?? throw new \DomainException('Ce compte n’existe plus.');
            $roles = $cible->getRoles();
            $estAdmin = in_array('ROLE_ADMIN', $roles, true);

            if ('supprimer' === $action) {
                if ($this->reservations->count(['user' => $cible]) > 0) {
                    throw new \DomainException('Impossible de supprimer un compte lié à des réservations.');
                }
                $this->em->remove($cible);
            } elseif ('promouvoir' === $action && !$estAdmin) {
                $cible->setRoles([...$roles, 'ROLE_ADMIN']);
            } elseif ('retrograder' === $action && $estAdmin) {
                $cible->setRoles(array_values(array_diff($roles, ['ROLE_ADMIN'])));
            } else {
                throw new \DomainException('Cette action ne correspond plus au rôle actuel du compte.');
            }

            $this->em->flush();
        });
    }
}
