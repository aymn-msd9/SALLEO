# Phase 6 – Réservations

Le projet conserve MariaDB 10.4 de XAMPP (10.4.32 lors des tests), contrairement à MySQL 8 prévu au §6.2 du cahier des charges. Les tests utilisent une instance locale dédiée, indépendante de la base de développement. Doctrine ajoute le suffixe `_test` au nom défini dans `.env.test`.

Depuis la racine du projet, dans PowerShell, initialiser le répertoire uniquement s’il est absent puis lancer le serveur dans un terminal dédié.

```powershell
if (!(Test-Path var/phase6-db)) {
    C:/xampp/mysql/bin/mysql_install_db.exe "--datadir=$PWD/var/phase6-db" --port=33306
}
C:/xampp/mysql/bin/mysqld.exe "--defaults-file=$PWD/var/phase6-db/my.ini" --bind-address=127.0.0.1 --console
```

Dans un second terminal, sans surcharge de DATABASE_URL ni TEST_TOKEN, vérifier le port et le nom de la base avant les migrations.

```powershell
php bin/console --env=test doctrine:database:create --if-not-exists
php bin/console --env=test dbal:run-sql "SELECT DATABASE(), @@port"
# Résultat attendu : room_booking_phase6_test, 33306
php bin/console --env=test doctrine:migrations:migrate --no-interaction
php vendor/bin/phpunit
C:/xampp/mysql/bin/mysqladmin.exe --no-defaults --host=127.0.0.1 -P33306 -uroot shutdown
```

Lancer la suite seule sur cette instance. Le test concurrent utilise deux processus PHP et vérifie la présence simultanée d’une requête de verrouillage de salle et d’une attente de verrou InnoDB avant de valider la première transaction. Chaque test supprime uniquement ses propres données.
