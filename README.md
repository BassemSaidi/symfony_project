# Intervenio • Invitations et activation des comptes

## 1. Installation locale recommandée

Extraire dans C:\dev pour obtenir C:\dev\Intervenio\installer.cmd. Conserver l'ancien dossier et son historique Git. Utiliser un dossier neuf hors de htdocs. Le serveur doit exposer uniquement public/.
Démarrer MySQL dans XAMPP. Apache est facultatif pour phpMyAdmin. Les dépendances PHP, dont Symfony Mailer, sont incluses.

Dans PowerShell, exécuter les commandes une par une, en s'arrêtant à la première erreur.

    Set-Location C:\dev\Intervenio
    $php = 'C:\xampp\php\php.exe'
    & $php -v
    & $php -m | Select-String 'pdo_mysql|openssl'
    .\installer.cmd

PHP 8.2 minimum. Par défaut, la base de test intervenio_invites utilise root sans mot de passe sur le port 3306. Si ces valeurs diffèrent, créer .env.local à côté de composer.json avant l'installation et adapter cette ligne. Encoder les caractères spéciaux des identifiants dans les URL.

    DATABASE_URL="mysql://root:MOT_DE_PASSE@127.0.0.1:3306/intervenio_invites?charset=utf8mb4"

Le script initialise APP_SECRET, crée la base, applique trois migrations et vérifie le schéma. Pour une première installation, remplacer l'adresse d'exemple ci-dessous par celle de l'administrateur et choisir un mot de passe Intervenio personnel, différent du mot de passe Gmail. La saisie est masquée. Minimum 12 caractères et maximum 72 octets.

    & $php bin/console app:create-admin admin@entreprise.tn
    .\demarrer.cmd

Accéder à http://127.0.0.1:8000/login puis cliquer sur Gérer les invitations. Pour les prochains démarrages, lancer MySQL et uniquement demarrer.cmd. Ctrl+C arrête le serveur. Le serveur PHP fonctionne sans symfony.exe.

### Commandes équivalentes si les fichiers CMD sont indisponibles
Depuis le même dossier après définition de $php, remplacer installer.cmd par les six commandes suivantes.

    & $php bin/init.php
    & $php bin/create-db.php
    & $php bin/console doctrine:migrations:migrate --no-interaction
    & $php bin/console doctrine:schema:validate
    & $php bin/console app:check-data
    & $php bin/console lint:twig templates

Créer l'administrateur comme indiqué plus haut. Pour remplacer demarrer.cmd, utiliser cette commande.

    & $php -S 127.0.0.1:8000 -t public

## 2. Tester sans envoyer de courriel
Le mode par défaut MAILER_DSN=null://null produit un fichier HTML privé par destinataire, sans envoi externe. Ouvrir http://127.0.0.1:8000/admin/invitations après connexion comme administrateur.
1. Choisir Client, saisir une adresse de test et un département, par exemple Finance. Choisir Technicien pour imposer IT.
2. Cliquer sur Générer l'aperçu. Dans le dossier var\mail-preview, ouvrir le dernier fichier HTML. Pour tester le destinataire sur le même PC, copier le lien du bouton dans une fenêtre privée afin de ne pas utiliser la session de l'administrateur.
3. Saisir prénom, nom et deux fois le même mot de passe. Le compte et le profil sont créés ensemble. Se connecter avec l'adresse invitée et le nouveau mot de passe.
4. Vérifier que le lien ne peut plus servir. Réinviter une adresse en attente remplace son lien précédent. Annuler invalide le lien immédiatement. Le délai de 3 600 secondes démarre à l'émission. L'affichage utilise l'heure de Tunis.
5. Supprimer les aperçus privés après les tests. Les liens et les journaux du serveur peuvent contenir le jeton. Ne pas les publier.

## 3. Paramétrer Gmail professionnel avec Symfony Mailer
Un seul compte d'expédition est configuré pour l'application. Les administrateurs web ne saisissent aucun mot de passe Gmail. Activer la validation en deux étapes et créer un mot de passe d'application Intervenio sur https://myaccount.google.com/apppasswords si Google Workspace le permet. Sinon contacter le responsable Workspace pour un transport SMTP autorisé.

Arrêter le serveur. Ouvrir .env.local et conserver APP_SECRET ainsi que DATABASE_URL si elle existe. Ajouter les lignes ci-dessous en remplaçant l'adresse aux deux endroits et le code Google sans espaces. Dans le DSN, %40 représente @. Ne pas utiliser le mot de passe principal.

    INVITE_FROM="admin@entreprise.tn"
    MAILER_DSN="smtps://admin%40entreprise.tn:CODE_APPLICATION@smtp.gmail.com:465"
    DEFAULT_URI="http://127.0.0.1:8000"

    C:\xampp\php\php.exe bin/console cache:clear
    .\demarrer.cmd

Vérifier que le bandeau indique Envoi SMTP et envoyer une NOUVELLE invitation. Une acceptation SMTP ne garantit pas le dépôt en boîte de réception. Vérifier aussi le dossier spam.
127.0.0.1 fonctionne uniquement sur le PC qui héberge le projet. Pour un destinataire externe, déployer l'application sur un serveur HTTPS accessible, avec la racine public/, APP_ENV=prod, APP_DEBUG=0, des secrets distincts et un compte MySQL dédié. Remplacer DEFAULT_URI par l'origine HTTPS réelle, sans chemin. Changer l'URL seule ne publie pas le projet. Ne pas exposer le serveur de développement XAMPP. Ne pas utiliser en ligne les comptes de démonstration d'une ancienne base.

## 4. Alternative pour conserver les données de la version Entities
Sauvegarder d'abord la base par export SQL dans phpMyAdmin. Tester sur une copie. Cette option remplace installer.cmd. Dans une extraction propre, configurer .env.local avec l'URL de la base existante. Ne pas copier l'ancien .env. Exemple pour la version précédente :

    DATABASE_URL="mysql://root:@127.0.0.1:3306/intervenio_entities?charset=utf8mb4"

    .\upgrade.cmd

Vérifier le nom de la base et les deux migrations précédentes puis confirmer avec UPGRADE. Le script applique les migrations manquantes et synchronise les profils. Il convertit aussi les anciens mots de passe en clair reconnus par la procédure de migration. Les hachages PHP standards sont conservés. Ne pas utiliser cette conversion avec un format de mot de passe inconnu. Les techniciens existants obtiennent IT. Les départements des anciens clients restent vides en l'absence d'information. Les nouveaux clients doivent avoir un département.
Utiliser un administrateur existant ou en créer un avec app:create-admin. Lancer demarrer.cmd. Conserver les anciens comptes de démo sur un poste local uniquement.

## 5. Vérifications et dépannage
- Les neuf entités métier et les dix clés étrangères métier sont vérifiées par app:check-data. La table technique account_invitation est gérée avec Doctrine DBAL, en plus de doctrine_migration_versions. Le champ app_user.departement contient le département. Le rôle et l'adresse sont lus depuis l'invitation au moment de l'activation.
- Consulter les invitations dans le tableau administrateur, limité aux 100 dernières adresses. Le stockage des invitations contient une empreinte du jeton et son échéance. Le compte n'existe pas encore au stade En attente.
- En cas d'erreur MySQL 1045 vérifier les identifiants. Pour 2002 vérifier le service et le port. En cas d'erreur SMTP vérifier OpenSSL, le certificat racine PHP, le code Google et les autorisations Workspace. Ne pas désactiver la vérification TLS.
- Si le port 8000 est occupé, utiliser le port 8001 pour le serveur et DEFAULT_URI, puis générer de nouveaux liens.
- Ne pas partager .env.local, var/, les mots de passe ou les liens. Le dossier vendor est fourni dans le ZIP. Après un clonage Git sans vendor, exécuter php bin/init.php puis composer install.
