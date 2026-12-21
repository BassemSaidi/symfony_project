# Intervenio — Prototype Login et Sign Up en pop-up

Version **sans backend d'authentification et sans base de données**, dérivée de la landing page Symfony `symfony_project-main.zip`. Le logo, les images et le contenu existants sont conservés. Le pop-up ouvre la connexion ou l'inscription sans quitter la landing page, avec un fond flouté, un panneau photo, des champs et des contrôles de validation.

Les formulaires sont uniquement des **simulations locales** : aucun appel réseau, aucune session de connexion, aucun compte créé, aucune donnée sauvegardée. Ils utilisent des valeurs fictives. Ne pas saisir de mot de passe réel. Même en désactivant JavaScript, les formulaires HTML `method="dialog"` ne transmettent pas de données à un serveur.

## 1. Test immédiat (sans PHP, Composer, XAMPP ni Internet)

1. Décompresser le ZIP dans un dossier.
2. Ouvrir `prototype.html` avec Chrome, Edge ou Firefox récent. Ne pas déplacer ce fichier séparément du dossier `public`.
3. Cliquer sur Connexion ou Inscription, ou sur Créer un compte dans le hero.

L'interface utilise des ressources Bootstrap et Bootstrap Icons locales (reprises du template iLanding fourni). Les polices système servent de repli hors ligne.

## 2. Test avec Symfony (sans MySQL)

Dans CMD sous Windows, après avoir extrait le projet :

```cmd
cd /d C:\xampp\htdocs\Intervenio
composer install
php bin/console cache:clear
symfony server:start
```

Utiliser l'URL indiquée par Symfony CLI, généralement `http://127.0.0.1:8000/`. PHP 8.2+ et Composer sont nécessaires pour cette méthode. Les versions des dépendances PHP et le `composer.lock` de la landing d'origine sont conservés. Pas besoin de MySQL, de Doctrine, de migrations ou de Symfony Security. Si Symfony CLI n'est pas disponible, utiliser `php -S 127.0.0.1:8000 -t public` pour le développement local.

## 3. Scénarios de test

- **Connexion** : cliquer sur Connexion > Utiliser des données fictives > Se connecter. Un message indique que la simulation est valide, sans authentifier de compte.
- **Inscription** : sélectionner Inscription > Utiliser des données fictives > Créer mon compte. Un message confirme uniquement la validation du formulaire.
- **Validation** : modifier le champ de confirmation du mot de passe, puis soumettre. L'interface doit refuser les valeurs différentes. Les champs e-mail obligatoires sont contrôlés par le navigateur.
- **Navigation** : vérifier les onglets et le lien du bas, le bouton afficher/masquer, la fermeture avec X, Échap ou le clic hors fenêtre. La landing page doit rester au même endroit.
- **Mobile** : tester en diminuant la largeur du navigateur. L'image latérale disparaît et le pop-up s'adapte, avec défilement si son contenu est plus haut que l'écran.

## 4. Fichiers à intégrer dans un autre projet

- `templates/landing/_auth_modal.html.twig` : contenu du pop-up, connexion et inscription.
- `templates/landing/index.html.twig` : boutons et inclusion de la fenêtre.
- `templates/base.html.twig` : chargement du CSS et du JavaScript (fusionner les liens nécessaires si vous avez déjà un layout).
- `public/css/auth-modal.css` : apparence, fond flouté et responsive.
- `public/js/auth-modal.js` : ouverture, changement de formulaire, fermeture, validation et données fictives.
- `public/vendor/` : ressources Bootstrap locales pour le test hors ligne. Inutile de charger deux versions de Bootstrap si votre projet en charge déjà une.
- `public/images/` : logo et photo d'origine si absents de l'autre projet.

Pour l'intégration dans la version avec authentification réelle, garder la logique Symfony Security et les formulaires existants : transformer ensuite les formulaires du pop-up en formulaires Symfony avec POST, CSRF et validation serveur. Retirer les messages de simulation. Ce prototype ne remplace pas ces protections et n'utilise pas le backend de la version précédente.

## 5. Vérification

Contrôles statiques des références HTML/Twig/assets, des identifiants uniques, de la syntaxe JavaScript et des fichiers d'archive. Les tests JavaScript simulés vérifient notamment l'ouverture et le changement de formulaire, la validation et la fermeture (`node tests/auth-modal.test.cjs`). Le prototype et ses ressources ont également été servis avec succès par un serveur HTTP local. Le navigateur et Symfony ne peuvent pas être exécutés dans l'environnement qui a produit cette archive ; suivre les scénarios ci-dessus pour un test visuel réel.

Licences des ressources : conserver les mentions Bootstrap et Bootstrap Icons présentes dans les fichiers distribués. La landing d'origine et ses images sont fournies par l'utilisateur. Aucun template tiers premium n'a été copié.
