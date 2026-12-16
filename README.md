# BioScope — Comprendre les Échelles du Vivant

Application web pédagogique en **PHP procédural (`mysqli`)** et **MySQL** permettant d'explorer les ordres de grandeur en biologie (du micromètre au mètre), de gérer une liste personnelle de révision et de s'auto-évaluer via un mini-quiz.

## Fonctionnalités principales

- **Accueil (`index.php`)** : présentation de la plateforme, statistiques dynamiques, accès rapide par domaine d'échelle et textes éditables par l'administrateur.
- **Exploration & Recherche (`explorer.php`)** : affichage des fiches du vivant illustrées avec recherche par mot-clé et filtres par catégorie, échelle et tags (*many-to-many*).
- **Fiches à réviser (`reviser.php`)** : fonctionnalité réservée aux utilisateurs connectés ; sauvegarde en base de données par compte avec suivi de statut (`À revoir` / `Ok`).
- **Mini-Quiz (`quiz.php`)** : QCM réservé aux utilisateurs connectés avec calcul du score, correction détaillée et sauvegarde des réponses par compte.
- **Espace Utilisateur (`compte.php`)** : inscription (avec e-mail de bienvenue envoyé via SMTP), connexion, déconnexion et suppression de compte.
- **Administration (`admin.php`)** : accès protégé (`role = admin`) pour gérer le contenu de l'accueil, les catégories, les tags, les fiches (avec upload/suppression d'image), les questions du quiz, les comptes utilisateurs (reset mot de passe par e-mail, suppression) et le journal d'activités.

## Installation locale (Laragon)

1. Placer le dossier `bioscope-php` dans le répertoire web (`C:\laragon\www\bioscope-php`).
2. Démarrer **Apache** et **MySQL** (ainsi que **Mailpit** sur le port `1025` pour visualiser les e-mails en local sur `http://localhost:8025`).
3. Ouvrir `http://localhost/bioscope-php/install.php` dans le navigateur pour créer automatiquement la base `bioscope_db`, les tables et les données initiales.
4. Accéder à l'application sur `http://localhost/bioscope-php/index.php`.

## Autres installations locales (sans Laragon)

### Option 1 : XAMPP ou WampServer (Windows / macOS / Linux)

1. Copier le dossier `bioscope-php` dans le répertoire web du serveur :
   - **XAMPP :** `C:\xampp\htdocs\bioscope-php` (ou `/opt/lampp/htdocs/bioscope-php` sous Linux)
   - **WampServer :** `C:\wamp64\www\bioscope-php`
2. Ouvrir le panneau de contrôle et démarrer **Apache** et **MySQL**.
3. Vérifier si besoin les identifiants de connexion (hôte, utilisateur, mot de passe) et les paramètres SMTP dans `config.php`.
4. Ouvrir `http://localhost/bioscope-php/install.php` dans le navigateur pour initialiser la base `bioscope_db` et les données de départ.
5. Accéder à l'application sur `http://localhost/bioscope-php/index.php`.

### Option 2 : Serveur intégré PHP + MySQL standalone

1. S'assurer que **PHP** (avec l'extension `mysqli` activée) et **MySQL** sont installés et que le service MySQL est démarré.
2. Vérifier la configuration de la base de données et de SMTP dans `config.php`.
3. Dans un terminal, se placer à la racine du projet `bioscope-php` et lancer le serveur PHP :
   ```bash
   php -S localhost:8000

## Compte administrateur par défaut

- **E-mail :** `admin@bioscope.local`
- **Mot de passe :** `Admin123!`

## Structure du projet

- `config.php` : configuration MySQL et SMTP.
- `db.php` : connexion procédurale `mysqli`.
- `fonctions.php` : requêtes préparées, helpers d'affichage, upload d'images et envoi SMTP.
- `install.php` : création de la base de données, des tables et insertion des données de départ.
- `index.php`, `explorer.php`, `reviser.php`, `quiz.php`, `compte.php`, `admin.php` : pages de l'application.
- `style.css` : feuille de style responsive.