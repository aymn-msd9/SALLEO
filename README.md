# SALLEO — Réservation de salles

Application Symfony 7.4 en français. Les utilisateurs consultent les salles, demandent un créneau et suivent leurs réservations. Les administrateurs traitent les demandes, gèrent les salles et les comptes et consultent les statistiques.

Le paiement est une simulation sans carte ni débit réel. Une réservation payée ne peut plus être annulée. C'est un choix du projet, car aucun remboursement n'est simulé.

## 1. Préparer Windows

Utiliser PowerShell, Git, Composer 2 et XAMPP installé dans `C:\xampp`. Démarrer le service **MySQL** de XAMPP (MariaDB). Le site utilise le serveur intégré de PHP. Prévoir un accès Internet pour Composer et les ressources JavaScript et CSS gérées par AssetMapper. Apache, Symfony CLI, Node.js et Docker ne sont pas nécessaires.

```powershell
Get-Command git, php, composer
php -v
php -m
composer --version
C:/xampp/mysql/bin/mysql.exe --no-defaults --host=127.0.0.1 -P3306 -uroot -e "SELECT VERSION(), DATABASE(), @@port; SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='room_booking_install_check'"
```

Vérifier PHP 8.2 ou supérieur (ici 8.2.12), avec `ctype`, `iconv`, `curl`, `intl`, `mbstring`, `openssl`, `pdo_mysql` et `zip`. En cas de module absent, vérifier le fichier réellement utilisé avec `php --ini`. Le guide suppose le compte local XAMPP par défaut, uniquement sur une machine de développement isolée. Avec un autre compte, adapter la connexion locale et le contrôle d'URL ensemble. Ne jamais publier ses identifiants.

Attendre MariaDB 10.4.32, aucune base sélectionnée, le port 3306 et aucun résultat pour la seconde requête. **Si la base existe déjà, arrêter cette installation neuve.** Exécuter les commandes une par une et arrêter à la première erreur.

## 2. Cloner et configurer

Exemple à partir du dépôt local. Remplacer uniquement la source par l'adresse du dépôt si nécessaire. Le dossier cible doit être neuf.

```powershell
git clone --no-local C:\dev\room-booking C:\dev\room-booking-install-check
Set-Location C:\dev\room-booking-install-check
```

Ne recopier ni `vendor`, ni `var`, ni les fichiers locaux de configuration. Les variables du système ont priorité sur les fichiers Symfony. Créer des fichiers locaux ignorés par Git depuis la racine du clone.

```powershell
if ($env:DATABASE_URL -or $env:APP_ENV -or $env:TEST_TOKEN -or $env:MAILER_DSN -or $env:SYMFONY_DOTENV_PATH) { throw 'Ouvrir un terminal sans surcharge' }
if ((Test-Path .env.local) -or (Test-Path .env.dev.local) -or (Test-Path .env.local.php)) { throw 'Configuration locale existante' }
$secret = php -r "echo bin2hex(random_bytes(32));"
if ($secret.Length -ne 64) { throw 'Erreur PHP' }
Set-Content .env.dev.local "APP_SECRET=$secret" -Encoding ascii
Set-Content .env.local -Encoding ascii -Value @(
  'DATABASE_URL="mysql://root@127.0.0.1:3306/room_booking_install_check?serverVersion=10.4.32-MariaDB&charset=utf8mb4"'
  'DEFAULT_URI=http://127.0.0.2:8001'
  'MAILER_DSN=smtp://127.0.0.1:1025'
)
```

La clé aléatoire est propre à cette installation. La conserver entre les démarrages. Ne jamais ajouter les fichiers `*.local` à Git.

## 3. Installer et initialiser

```powershell
composer install --no-interaction --prefer-dist
```

Composer utilise `composer.lock`, prépare le cache et exécute notamment `importmap:install`. Vérifier ensuite l'URL effective sans afficher de mot de passe. Continuer uniquement si le résultat est **OK**.

```powershell
php -r "require 'vendor/autoload.php'; (new Symfony\Component\Dotenv\Dotenv())->bootEnv('.env'); if (`$_SERVER['DATABASE_URL'] !== 'mysql://root@127.0.0.1:3306/room_booking_install_check?serverVersion=10.4.32-MariaDB&charset=utf8mb4') exit(1); echo 'OK';"
```

Créer la base une seule fois. Après la deuxième commande, vérifier **room_booking_install_check** sur **3306** avant toute migration.

```powershell
php bin/console doctrine:database:create
php bin/console dbal:run-sql "SELECT DATABASE() AS base_active, @@port AS port, VERSION() AS version_db"
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console doctrine:fixtures:load --append --no-interaction
php bin/console dbal:run-sql "SELECT (SELECT COUNT(*) FROM users) AS comptes, (SELECT COUNT(*) FROM rooms) AS salles, (SELECT COUNT(*) FROM reservations) AS demandes"
```

Les fixtures créent **3 comptes, 12 salles et 9 réservations** datées relativement au jour du chargement. Utiliser `--append` uniquement sur les tables neuves. Ne pas rejouer le chargement sur une base peuplée. Pour une mise à jour, sauvegarder la base concernée et appliquer uniquement les migrations nécessaires.

| Rôle | Adresse de démonstration | Mot de passe de démonstration |
| --- | --- | --- |
| Administrateur | admin@salleo.ma | Admin123! |
| Utilisatrice | sara@salleo.ma | User123! |
| Utilisateur | youssef@salleo.ma | User123! |

## 4. Lancer Mailpit et le site

Dans un autre terminal, utiliser le binaire Windows vérifié selon [le guide Mailpit](MAILPIT.md), depuis son dossier. Un exécutable déjà installé peut être réutilisé par chemin absolu. Cette commande conserve les messages en mémoire pour la session.

```powershell
.\mailpit.exe --smtp 127.0.0.1:1025 --listen 127.0.0.1:8025
```

Ouvrir [Mailpit](http://127.0.0.1:8025). Le serveur SMTP local écoute sur 1025. Les demandes, acceptations et refus envoient un message synchrone après validation de la transaction. Aucun worker à lancer. Sans Mailpit, utiliser `MAILER_DSN=null://null` dans `.env.local` pour désactiver la livraison locale. Une panne SMTP est journalisée et la décision reste enregistrée.

Depuis le clone, lancer le site sur une adresse de boucle locale distincte pour éviter de confondre deux installations.

```powershell
php -S 127.0.0.2:8001 -t public public/index.php
```

Garder le terminal ouvert. Vérifier l'adresse annoncée avant d'ouvrir [SALLEO](http://127.0.0.2:8001/). Utiliser exactement `127.0.0.2` pour cette installation, car `localhost` peut conduire à un autre projet. Consulter les salles, puis se connecter avec Sara pour voir ses cinq demandes et avec le compte administrateur pour voir les deux graphiques du tableau de bord. Arrêter PHP et Mailpit avec Ctrl+C dans chaque terminal.

## 5. Exécuter PHPUnit sur une instance indépendante

Garder les terminaux à la racine du clone. Fermer Mailpit si souhaité. Vérifier que le port 33306 est libre et que les variables `DATABASE_URL`, `APP_ENV` et `TEST_TOKEN` ne sont pas imposées par le système. Ne pas charger de fixtures dans cette base.

**Premier terminal.** Initialiser une seule fois un répertoire vierge sous `var`. Ne jamais partager le répertoire de données de XAMPP. Si la commande de contrôle affiche une ligne en écoute, identifier le service avant de continuer.

```powershell
netstat -ano | Select-String ':33306 .*LISTENING'
if (Test-Path var/phase6-db) { throw 'Instance déjà initialisée' }
C:/xampp/mysql/bin/mysql_install_db.exe "--datadir=$PWD/var/phase6-db" --port=33306
```

Démarrer ensuite cette instance à chaque session et attendre le message indiquant que le serveur accepte les connexions.

```powershell
C:/xampp/mysql/bin/mysqld.exe "--defaults-file=$PWD/var/phase6-db/my.ini" --bind-address=127.0.0.1 --innodb-use-native-aio=0 --innodb-buffer-pool-load-at-startup=0 --console
```

**Second terminal.** Symfony ignore `.env.local` en test. Le fichier `.env.test` fixe le port 33306 et Doctrine ajoute `_test`. Le démarrage de PHPUnit contrôle aussi l'environnement, l'hôte, le port et le nom de base avant suffixe.

```powershell
C:/xampp/mysql/bin/mysql.exe --no-defaults --host=127.0.0.1 -P33306 -uroot -e "SELECT @@port, @@datadir"
```

Vérifier le port **33306** et le répertoire **du clone** avant de créer la base.

```powershell
php bin/console --env=test doctrine:database:create
php bin/console --env=test dbal:run-sql "SELECT DATABASE(), @@port, @@datadir"
```

Continuer seulement si le résultat indique **room_booking_phase6_test**, **33306** et le répertoire du clone sous `var/phase6-db`.

```powershell
php bin/console --env=test doctrine:migrations:migrate --no-interaction
php vendor/bin/phpunit
```

Les fois suivantes, omettre la création. Exécuter la suite seule, car les tests de concurrence utilisent deux processus et les verrous InnoDB. Après la suite, arrêter proprement cette instance depuis le second terminal.

```powershell
C:/xampp/mysql/bin/mysqladmin.exe --no-defaults --host=127.0.0.1 -P33306 -uroot shutdown
```

## Choix techniques

- **MariaDB 10.4.32** est fournie par XAMPP, en écart à MySQL 8 prévu au §6.2 du cahier des charges. Doctrine utilise le pilote `pdo_mysql`, le schéma d'URL `mysql://`, le jeu `utf8mb4` et la version explicite `10.4.32-MariaDB`.
- **Doctrine DBAL** permet à `RoomRepository::heuresAccepteesParSalle()` de calculer en SQL les durées avec `TIME_TO_SEC`. La jointure externe conserve les salles sans réservation acceptée. Le graphique affiche les heures acceptées du mois civil indiqué, y compris les zéros. Cette requête dépend du dialecte MariaDB/MySQL.
- **Compose facultatif** propose MariaDB sur `127.0.0.1:3307` dans un volume distinct et Mailpit sur 1025 et 8025. Pour cette variante, définir `SALLEO_DB_PASSWORD` dans l'environnement, utiliser le compte `salleo` sur 3307 et adapter l'URL locale et son contrôle. Ne pas lancer simultanément deux Mailpit. Le parcours ci-dessus utilise XAMPP.
