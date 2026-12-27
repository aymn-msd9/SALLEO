# Notifications locales de SALLEO sous Windows

Les demandes, acceptations et refus déclenchent chacun un message au demandeur après validation de la transaction. Symfony Mailer envoie directement le message, sans worker Messenger ni nouvelle tentative. L’annulation ne déclenche aucun envoi.

## Démarrage sans Docker

1. Si le binaire est absent, télécharger `mailpit-windows-amd64.zip` depuis les [versions officielles de Mailpit](https://github.com/axllent/mailpit/releases). Vérifier le SHA-256 avec `Get-FileHash` avant extraction. Placer `mailpit.exe` dans `var/mailpit/`, ignoré par Git. La version testée est la v1.35.1.
2. Dans `.env.local`, ajouter ou remplacer uniquement la ligne `MAILER_DSN=smtp://127.0.0.1:1025`. Aucun identifiant n’est nécessaire. Ne jamais versionner ce fichier.
3. Dans PowerShell, depuis la racine du projet, lancer la commande suivante et garder le terminal ouvert.

```powershell
.\var\mailpit\mailpit.exe --smtp 127.0.0.1:1025 --listen 127.0.0.1:8025 --database var/mailpit/salleo.db
```

Ouvrir [la boîte Mailpit](http://127.0.0.1:8025) pour consulter les messages capturés localement. Les messages sont conservés dans le fichier SQLite de Mailpit. Pour arrêter le serveur, utiliser Ctrl+C.

## Vérification de CR-10

Créer deux demandes avec un compte de démonstration. En accepter une et refuser l’autre depuis l’administration. Vérifier les quatre messages, le destinataire, les créneaux et le lien vers « Mes réservations ».

Arrêter Mailpit et créer une troisième demande. Vérifier sa présence après rechargement de « Mes réservations » et rechercher « Échec de notification de réservation » dans `var/log/dev.log`. La connexion et les opérations sur la socket SMTP ont un délai de deux secondes chacune. Une panne ne modifie pas le statut enregistré. Pour travailler sans SMTP hors de cet essai, utiliser `MAILER_DSN=null://null` dans `.env.local`.

La [suite PHPUnit](tests/README.md) utilise toujours le transport `null://null` en environnement de test. Elle fonctionne sans Mailpit et sans accès à un serveur de messagerie.
