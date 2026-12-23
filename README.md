# Intervenio — Gestion des interventions techniques

Application Symfony 7.4 du projet SmartFix : demande, affectation, suivi et export des interventions.

**Réalisé :** page d'accueil, base de données (9 tables), connexion par e-mail avec trois rôles, administration des utilisateurs, départements, catégories et équipements, cycle de vie des interventions, filtres et export Excel, e-mails, commentaires, notifications et évaluations.

## Installation

L'export Excel demande les extensions PHP `gd` et `zip`. Dans XAMPP, retirer le `;` devant `extension=gd` et `extension=zip` dans `C:\xampp\php\php.ini`, sinon `composer install` échoue.

Il faut PHP 8.2+, Composer et MySQL ou MariaDB (XAMPP convient : démarrer MySQL dans son panneau de contrôle).

1. Créer à la racine un fichier `.env`. Il est ignoré par Git : chacun a le sien.

   ```dotenv
   APP_ENV=dev
   APP_SECRET=une-longue-valeur-aleatoire
   APP_SHARE_DIR=var/share
   DEFAULT_URI=http://localhost
   DATABASE_URL="mysql://root:@127.0.0.1:3306/intervenio?serverVersion=10.4.32-MariaDB&charset=utf8mb4"
   ```

   `root` sans mot de passe est le réglage par défaut de XAMPP. Adapter l'utilisateur, le mot de passe et `serverVersion` si besoin.

2. Installer les dépendances et créer la base :

   ```
   composer install
   php bin/console doctrine:database:create
   php bin/console doctrine:migrations:migrate
   php bin/console doctrine:fixtures:load
   ```

   **Attention :** `doctrine:fixtures:load` vide la base avant d'y mettre les données de démonstration.

3. Lancer le site avec `symfony server:start`, ou `php -S 127.0.0.1:8000 -t public`, puis ouvrir <http://127.0.0.1:8000>.

## Comptes de démonstration

| E-mail | Rôle | Espace |
| --- | --- | --- |
| `admin@intervenio.test` | `ROLE_ADMIN` | `/admin` |
| `demandeur@intervenio.test` | `ROLE_DEMANDEUR` | `/demandeur` |
| `intervenant@intervenio.test` | `ROLE_INTERVENANT` | `/intervenant` |
| `inactif@intervenio.test` | compte désactivé | connexion refusée |

Leur mot de passe commun est la constante `MOT_DE_PASSE` de `src/DataFixtures/AppFixtures.php`. Ces comptes ne doivent pas être chargés en production.

Il n'y a pas d'inscription publique : l'administrateur crée les comptes dans `/admin/utilisateurs`. Un compte se désactive mais ne se supprime pas, pour garder l'historique.

## Cycle d'une intervention

| Action | Qui | Statut |
| --- | --- | --- |
| Créer la demande | demandeur | EN_ATTENTE |
| Annuler, avant l'affectation | demandeur | EN_ATTENTE → ANNULEE |
| Affecter un intervenant | administrateur | EN_ATTENTE → AFFECTEE |
| Démarrer | intervenant affecté | AFFECTEE → EN_COURS |
| Terminer, avec un rapport | intervenant affecté | EN_COURS → TERMINEE |
| Clôturer | administrateur | TERMINEE → CLOTUREE |

L'administrateur peut changer d'intervenant tant que le travail n'a pas commencé. Tout changement de statut passe par `src/Service/CycleIntervention.php`, qui écrit l'historique. `src/Security/InterventionVoter.php` décide qui peut agir.

Le demandeur, l'intervenant affecté et l'administrateur peuvent commenter. Le demandeur peut évaluer une fois, de 1 à 5, quand l'intervention est terminée ou clôturée. Chaque étape crée des notifications dans l'application (`src/Service/Notificateur.php`).

## E-mails

| Moment | Destinataire |
| --- | --- |
| Nouvelle demande | les intervenants actifs dont la spécialité est la catégorie de la demande |
| Affectation, ou changement d'intervenant | l'intervenant choisi |
| Fin de l'intervention | le demandeur |

Par défaut, rien n'est envoyé. En développement, une copie de chaque message est enregistrée dans `var/emails`, à ouvrir dans un navigateur. Pour de vrais envois, définir dans `.env` :

```dotenv
MAILER_DSN=smtp://utilisateur:mot-de-passe@serveur:587
MAILER_FROM="Intervenio <adresse@votre-domaine>"
```

Si la messagerie est en panne, l'action est quand même enregistrée et l'erreur va dans le journal.

## Organisation

- `src/Service/ServiceExportExcel.php` : fichier Excel des interventions, avec les filtres affichés.
- `src/Entity`, `src/Enum`, `src/Repository` : modèle de données du diagramme de classes.
- `migrations` : schéma de la base. Après une modification d'entité : `php bin/console doctrine:migrations:diff`, puis `doctrine:migrations:migrate`.
- `config/packages/security.yaml` : connexion, déconnexion et accès par rôle.
- `src/Controller/Admin`, `src/Form`, `templates/admin` : pages d'administration.
- `src/Security/UserChecker.php` : refus des comptes désactivés.
- `templates/landing/_auth_modal.html.twig` et `public/js/auth-modal.js` : fenêtre de connexion.
- `templates/espace/base.html.twig` : gabarit commun des pages connectées.

## Tests

La base de test (`intervenio_test`) est à préparer une fois :

```
php bin/console doctrine:database:create --env=test
php bin/console doctrine:migrations:migrate --env=test
php bin/console doctrine:fixtures:load --env=test
```

Puis :

```
php bin/phpunit
node tests/auth-modal.test.cjs
```

Licences : conserver les mentions Bootstrap et Bootstrap Icons présentes dans `public/vendor`.
