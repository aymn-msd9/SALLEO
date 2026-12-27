# Phase 9 — Paiement simulé

Cette démonstration locale ne demande aucune donnée bancaire, ne contacte aucun prestataire et ne débite aucun compte. Une carte fictive et un paiement sur place simulé sont proposés. Les deux modes suivent les mêmes règles.

## Parcours

Dans « Mes réservations », ouvrir « Détail ». Seul le propriétaire d’une réservation acceptée, à venir, dans une salle active et encore impayée peut ouvrir la simulation. Le tarif fictif est de 100 MAD par heure. Le serveur multiplie la durée en minutes par 10 000 centimes et divise par 60, avec un seul arrondi au centime le plus proche.

- « Confirmer le paiement simulé » enregistre un succès et donne accès au reçu imprimable.
- « Simuler un échec » et « Annuler la simulation » enregistrent le résultat sans payer ni annuler la réservation. Une nouvelle tentative est possible tant que la réservation reste éligible.
- Le détail conserve toutes les tentatives. L’administration consulte le dernier état dans la liste des réservations. Les reçus sont privés.

## Décision du projet sur l’annulation

L’équipe a choisi de bloquer l’annulation d’une réservation dès qu’un paiement simulé a réussi, car aucun remboursement simulé n’est prévu. Cette règle complète le cahier des charges. Une tentative échouée ou annulée laisse les règles d’annulation habituelles en vigueur.

## Intégrité et installation

La migration Doctrine `Version20261227131500` crée uniquement la table `payments`. Sauvegarder la base avant application. Aucun retour arrière destructif automatique n’est fourni. Pour vérifier une sauvegarde, importer le fichier SQL avec la commande `SOURCE` du client MariaDB dans une nouvelle base vide.

Chaque formulaire reçoit une référence aléatoire unique liée au jeton CSRF et à la réservation. Une répétition du même envoi renvoie le résultat d’origine. Une nouvelle tentative utilise une nouvelle référence. Les paiements et les annulations verrouillent d’abord la salle, puis la réservation. Le service vérifie à nouveau le propriétaire et l’éligibilité avant d’insérer une tentative. Toutes les écritures de paiement doivent passer par ce service pour garantir un seul succès.

La [suite PHPUnit](tests/README.md) vérifie le parcours, les autorisations, le tarif, les doubles soumissions et les courses entre paiement et annulation sur MariaDB isolée.
