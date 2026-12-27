# SALLEO — Réservation de salles

SALLEO permet de demander une salle, de suivre une réservation et de simuler son paiement. Les administrateurs gèrent les demandes, les salles et les utilisateurs depuis un tableau de bord.

## 1. Préparer Windows

Installer Git, Composer 2 et XAMPP dans `C:\xampp`. Démarrer **MySQL** dans le panneau XAMPP. Apache et Docker ne sont pas nécessaires.

Dans PowerShell, vérifier que PHP 8.2 ou supérieur est accessible avec les extensions `ctype`, `iconv`, `curl`, `intl`, `mbstring`, `openssl`, `pdo_mysql` et `zip`.

```powershell
php -v
php -m
composer --version
```

## 2. Installer le projet

Cloner le dépôt ou extraire l'archive dans `C:\dev\room-booking`. Ouvrir PowerShell dans ce dossier. Générer la clé locale une seule fois, puis installer les dépendances avec une connexion Internet.

```powershell
Set-Location C:\dev\room-booking
$secret = php -r "echo bin2hex(random_bytes(32));"
Set-Content .env.dev.local "APP_SECRET=$secret" -Encoding ascii
composer install --no-interaction --prefer-dist
```

Le fichier `.env` utilise la base **room_booking** sur `127.0.0.1:3306` avec le compte local XAMPP par défaut. Si vos identifiants diffèrent, personnaliser `DATABASE_URL` dans `.env.local`. Les fichiers locaux restent hors de Git.

## 3. Créer la base et les données de démonstration

```powershell
php bin/console doctrine:database:create --if-not-exists
php bin/console doctrine:migrations:migrate --no-interaction
```

> **Attention — Ne chargez jamais les fixtures dans une base qui contient déjà des données.**

Sur une base vide, charger une seule fois les 3 comptes, 12 salles et 9 réservations de démonstration.

```powershell
php bin/console doctrine:fixtures:load --append --no-interaction
```

## 4. Ouvrir SALLEO

```powershell
php -S 127.0.0.1:8000 -t public public/index.php
```

Garder le terminal ouvert et accéder à [SALLEO](http://127.0.0.1:8000/). Arrêter le serveur avec Ctrl+C.

| Rôle | Adresse de démonstration | Mot de passe |
| --- | --- | --- |
| Administrateur | admin@salleo.ma | Admin123! |
| Utilisatrice | sara@salleo.ma | User123! |
| Utilisateur | youssef@salleo.ma | User123! |

Avec Sara, ouvrir « Mes réservations ». Avec l'administrateur, ouvrir « Administration » pour consulter les deux graphiques.

## 5. Recevoir les notifications avec Mailpit (facultatif)

Par défaut, la livraison des courriels est désactivée. Suivre le [guide Mailpit pour Windows](MAILPIT.md) pour installer le binaire. Ajouter `MAILER_DSN=smtp://127.0.0.1:1025` dans `.env.local`, puis lancer dans un autre terminal à la racine du projet :

```powershell
.\var\mailpit\mailpit.exe --smtp 127.0.0.1:1025 --listen 127.0.0.1:8025
```

Consulter [la boîte locale](http://127.0.0.1:8025). Les demandes, acceptations et refus déclenchent un envoi synchrone après validation de la transaction. Une panne SMTP est journalisée sans annuler la décision.

## 6. Lancer PHPUnit sur une base isolée

Ouvrir deux terminaux PowerShell dans le projet. Mailpit est inutile. Laisser `APP_ENV`, `DATABASE_URL` et `TEST_TOKEN` non définies dans le système pour que Symfony utilise `.env.test`.

**Terminal 1** — Initialiser une seule fois une instance MariaDB indépendante sur le port libre 33306.

```powershell
C:/xampp/mysql/bin/mysql_install_db.exe "--datadir=$PWD/var/phase6-db" --port=33306
```

À chaque session, démarrer cette instance et attendre qu'elle accepte les connexions.

```powershell
C:/xampp/mysql/bin/mysqld.exe "--defaults-file=$PWD/var/phase6-db/my.ini" --bind-address=127.0.0.1 --innodb-use-native-aio=0 --innodb-buffer-pool-load-at-startup=0 --console
```

**Terminal 2** — Doctrine ajoute le suffixe `_test`. La suite utilise exclusivement **room_booking_phase6_test** sur le port **33306**, sans fixtures.

```powershell
php bin/console --env=test doctrine:database:create --if-not-exists
php bin/console --env=test doctrine:migrations:migrate --no-interaction
php vendor/bin/phpunit
```

Après les tests, arrêter cette instance depuis le deuxième terminal.

```powershell
C:/xampp/mysql/bin/mysqladmin.exe --no-defaults --host=127.0.0.1 -P33306 -uroot shutdown
```

## Choix techniques

- **MariaDB 10.4.32** est fournie par XAMPP, en écart à MySQL 8 prévu au §6.2 du cahier des charges. Doctrine utilise `pdo_mysql` et `utf8mb4`.
- **Doctrine DBAL** permet de calculer les heures acceptées du mois avec `TIME_TO_SEC` dans `RoomRepository::heuresAccepteesParSalle()`. La jointure externe conserve les salles à zéro heure.
- **Paiement simulé** sans carte ni débit réel. Le projet interdit l'annulation d'une réservation payée car aucun remboursement n'est simulé.
