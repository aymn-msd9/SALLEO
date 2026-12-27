<?php

use App\Entity\User;
use App\Kernel;
use App\Service\UserService;
use Doctrine\ORM\EntityManagerInterface;

$_SERVER['APP_ENV'] = 'test';
require __DIR__.'/bootstrap.php';

$kernel = new Kernel('test', (bool) $_SERVER['APP_DEBUG']);
$kernel->boot();
$container = $kernel->getContainer()->get('test.service_container');
$em = $container->get(EntityManagerInterface::class);
if ('room_booking_phase6_test' !== $em->getConnection()->fetchOne('SELECT DATABASE()')) {
    throw new RuntimeException('Base de test incorrecte.');
}

$admin = $em->find(User::class, $argv[1]);
if (!in_array('ROLE_ADMIN', $admin->getRoles(), true)) {
    throw new RuntimeException('Le second administrateur doit encore voir son ancien rôle.');
}
try {
    $container->get(UserService::class)->gerer($admin, (int) $argv[2], 'supprimer');
    exit(1);
} catch (DomainException $e) {
    echo $e->getMessage();
}
