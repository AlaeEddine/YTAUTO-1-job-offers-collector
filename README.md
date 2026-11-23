# Collecteur d'offres d'emploi — Maroc

Application **Laravel + MySQL + Playwright/Chromium** pour gérer des sources d'offres
d'emploi marocaines, les crawler et administrer les offres collectées (recherche,
filtres, modération, dédoublonnage, historique des collectes).

## Sommaire

1. [Fonctionnalités](#fonctionnalités)
2. [Architecture](#architecture)
3. [Prérequis](#prérequis)
4. [Installation](#installation)
5. [Lancement](#lancement)
6. [Tester immédiatement (site de démonstration local)](#tester-immédiatement-site-de-démonstration-local)
7. [Configurer une nouvelle source à crawler](#configurer-une-nouvelle-source-à-crawler)
8. [Collecte : manuelle, par bouton, planifiée](#collecte--manuelle-par-bouton-planifiée)
9. [Dédoublonnage et protection des offres validées](#dédoublonnage-et-protection-des-offres-validées)
10. [Structure du projet](#structure-du-projet)
11. [Limites respectées](#limites-respectées)
12. [Dépannage](#dépannage)

## Fonctionnalités

### Gestion des sources (CRUD complet)

- Créer, modifier, activer/désactiver, supprimer des sources à crawler.
- Champs : nom du site, URL de départ, type de site, **sélecteurs CSS d'extraction**,
  méthode de **pagination**, **fréquence de collecte**, statut actif/inactif,
  délai de politesse, plafond de pages par exécution.
- Les sources sont stockées dans **MySQL** : le crawler utilise **exclusivement**
  cette liste, aucune liste de sites n'est codée en dur.

### Crawler (Node.js + Playwright/Chromium)

- Parcourt les sources **actives** enregistrées en base.
- Gère la pagination (lien « page suivante », numéro de page dans l'URL, bouton
  « afficher plus ») et les pages de résultats.
- Extrait les annonces sur la page de liste **et** leur page de détail.
- Logique d'extraction **adaptable par site** via les sélecteurs configurés en base.
- Enregistre les erreurs et le résultat de chaque collecte (tables `crawl_runs`,
  `crawl_errors`).
- Respect des limites d'accès : délai aléatoire entre requêtes, plafond de pages,
  timeouts, vérification de `robots.txt`, en-têtes de langue français, User-Agent
  identifiable.

### Informations des offres

Intitulé, société, salaire minimum/maximum, devise, périodicité, localisation,
type de contrat, expérience, niveau d'études, compétences, description complète,
date de publication, date limite de candidature, URL originale, source d'origine,
date de collecte. **Une information absente reste NULL — aucun salaire ni aucune
donnée n'est jamais inventé** (le parseur de salaires refuse les mentions vagues
comme « à négocier »).

### CRUD des offres

- Consulter, rechercher, filtrer (texte, source, ville, contrat, modération,
  visibilité, fourchette de salaire, tris).
- Ajouter, modifier, supprimer, activer/désactiver une offre.
- Consulter l'annonce originale (lien direct).
- Marquer une offre comme **validée** ou **rejetée**.
- Détection des doublons : sur l'**URL originale** (clé unique en base) et, en
  complément, sur **société + intitulé + localisation** (clé de dédoublonnage).

### Collecte

- Bouton **« Lancer le crawler »** (exécution en arrière-plan, historique en direct).
- Bouton **« Collecter »** par source.
- **Collecte automatique planifiée** par source (fréquence en minutes) via le
  scheduler Laravel.
- Historique complet des exécutions : pages parcourues, offres trouvées /
  ajoutées / mises à jour / ignorées (doublons ou validées), erreurs détaillées.

## Architecture

| Composant | Rôle |
| --- | --- |
| **Laravel 13** (PHP) | Application, CRUD, administration, planification, import et dédoublonnage |
| **MySQL / MariaDB** | Sources (`sources`), offres (`job_offers`), historique (`crawl_runs`, `crawl_errors`) |
| **Node.js + Playwright/Chromium** (`crawler/index.js`) | Collecte pilotée par la base, rendu JS, extraction par sélecteurs |

- **Aucun LLM** pour le scoring, la qualification ou le classement.
- **Aucun n8n**.
- **Aucun module** YouTube, TTS, avatar ou montage.

## Prérequis

- PHP ≥ 8.2 avec extensions : `pdo_mysql`, `mbstring`, `xml`, `curl`, `zip`, `intl`, `bcmath` (utile), `fileinfo`, `openssl`.
- Composer.
- MySQL 8+ ou MariaDB 10.6+.
- Node.js ≥ 18 avec npm.
- Réseau sortant vers les sites cibles (le crawler télécharge Chromium à l'installation
  Playwright, une seule fois).

## Installation

```bash
# 1. Dépendances PHP
composer install

# 2. Configuration
cp .env.example .env
php artisan key:generate
#   puis renseigner dans .env :
#     DB_CONNECTION=mysql
#     DB_HOST=127.0.0.1
#     DB_PORT=3306
#     DB_DATABASE=joboffers
#     DB_USERNAME=joboffers
#     DB_PASSWORD=...

# 3. Base de données
mysql -u root -e "CREATE DATABASE joboffers CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; \
  CREATE USER 'joboffers'@'localhost' IDENTIFIED BY 'joboffers'; \
  GRANT ALL PRIVILEGES ON joboffers.* TO 'joboffers'@'localhost';"
php artisan migrate --seed
#   le seed crée la source de démonstration locale + deux configurations
#   d'exemple (Rekrute, Emploi.ma) DÉSACTIVÉES et à vérifier avant activation.

# 4. Crawler Playwright
cd crawler && npm install && npx playwright install chromium && cd ..
```

## Lancement

```bash
php artisan serve          # http://localhost:8000
```

Interface : **Tableau de bord**, **Offres**, **Sources**, **Collectes** (barre de
navigation). Aucune authentification n'est exigée pour la version locale ; en
production, placez l'application derrière un reverse-proxy authentifié.

## Tester immédiatement (site de démonstration local)

Un mini-site d'annonces local (`demo-site/`) permet de valider tout le parcours
sans toucher à un vrai site :

```bash
php artisan crawler:serve-demo              # sert http://127.0.0.1:8077/
php artisan crawler:run --source=1         # collecte la source « Site de démonstration (local) »
```

Puis ouvrez http://localhost:8000/offres : 8 offres importées (salaires MAD
mensuels/annuels parsés, dates françaises reconnues, champs absents restés NULL,
un doublon « société + intitulé + localisation » ignoré).

Le site de démo contient volontairement : une annonce sans salaire, une mention
« à négocier » (NULL), un doublon d'URL et un doublon société/intitulé/lieu.

## Configurer une nouvelle source à crawler

Dans **Sources → Ajouter une source** :

1. **Identification** : nom, URL de départ (page de résultats), type, fréquence,
   délai entre requêtes (politesse), pages maximum par exécution.
2. **Sélecteurs d'extraction** (JSON) : structure attendue —
   ```json
   {
     "list": {
       "container": ".job-item",
       "fields": {
         "title":  { "selector": "h2" },
         "url":    { "selector": "h2 a", "attr": "href" },
         "company": { "selector": ".company" },
         "location": { "selector": ".location" }
       }
     },
     "detail": {
       "fields": {
         "salary": { "selector": ".salary", "regex": "Salaire\\s*:\\s*(.+)" },
         "skills": { "selector": ".skills li", "multiple": true },
         "description": { "selector": "#job-description" },
         "published_at": { "selector": ".publish-date", "regex": "Publi[ée]e? le\\s*(.+)" }
       }
     }
   }
   ```
   Champs reconnus : `title`, `url`, `company`, `location`, `salary`, `contract_type`,
   `experience`, `education_level`, `skills`, `description`, `published_at`,
   `application_deadline`. Chaque champ accepte `selector` (obligatoire),
   `attr` (`text` par défaut, `html`, `href`…), `regex` (nettoyage avec capture),
   `multiple` (liste), `fallback` (sélecteurs de secours). Un bouton
   **« Charger un modèle »** préremplit la structure.
3. **Pagination** : aucune / lien suivant (`a.next`) / numéro dans l'URL
   (modèle avec `{page}`) / bouton « afficher plus ».

Les deux sources d'exemple seedées (Rekrute, Emploi.ma) montrent des structures
réalistes mais leurs sélecteurs doivent être **vérifiés sur le site réel** avant
activation — elles sont livrées inactives pour cette raison.

## Collecte : manuelle, par bouton, planifiée

```bash
php artisan crawler:run --source=3   # une source précise
php artisan crawler:run --all        # toutes les sources actives
php artisan crawler:run --due         # sources actives dont la fréquence est échue
```

- Depuis l'interface : boutons **« Lancer le crawler »** (Collectes) et
  **« Collecter »** (Sources). L'exécution part en arrière-plan
  (`storage/logs/crawler-process.log`) et la page des collectes se rafraîchit.
- **Planification** : le scheduler relance `crawler:run --due` toutes les
  15 minutes ; chaque source n'est collectée que si sa propre fréquence est échue.
  Activez le scheduler côté système (crontab) :
  ```cron
  * * * * * cd /chemin/du/projet && php artisan schedule:run >> /dev/null 2>&1
  ```

## Dédoublonnage et protection des offres validées

- **URL originale** : clé unique en base. À la collecte, une offre existante est
  mise à jour (sans écraser les champs déjà renseignés par des valeurs nulles) ;
  en saisie manuelle, un doublon d'URL est bloqué (modifiez l'offre existante).
- **Société + intitulé + localisation** : clé normalisée (accents/ponctuation
  ignorés). En collecte, le doublon est ignoré ; en saisie manuelle, il peut être
  forcé par la case **« Forcer l'enregistrement »**.
- **Offres validées** : le crawler **ne les modifie jamais** sans intervention
  humaine (elles sont comptées « ignorées » et leurs données restent intactes).

## Structure du projet

```
app/Console/Commands/RunCrawlerCommand.php   # artisan crawler:run
app/Console/Commands/ServeDemoSiteCommand.php
app/Http/Controllers/...                     # Dashboard, Sources, Offres, Collectes
app/Http/Requests/SourceRequest.php           # validation (sélecteurs + pagination)
app/Http/Requests/JobOfferRequest.php
app/Models/{Source,JobOffer,CrawlRun,CrawlError}.php
app/Services/SalaryParser.php                # parseur de salaires (aucune invention)
app/Services/OfferImporter.php               # import + dédoublonnage
app/Services/CrawlerRunner.php               # orchestration Node/Playwright
app/Support/BackgroundCommand.php            # lancement arrière-plan nohup
crawler/index.js                             # crawler Playwright piloté par la base
crawler/package.json                         # dépendance playwright
database/migrations/..._create_{sources,job_offers,crawl_runs,crawl_errors}_table.php
database/seeders/{DemoSourceSeeder,ExampleSourcesSeeder}.php
demo-site/                                   # site local de test (pagination, doublons)
resources/views/...                          # interface Blade en français
routes/web.php · routes/console.php          # routes + scheduler
public/css/app.css · public/js/app.js        # style autonome (aucun CDN)
```

## Limites respectées

- Délai configurable (± variation aléatoire) entre chaque requête, nombre de pages
  plafonné par source et par exécution, timeout par page, arrêt après échecs répétés.
- `robots.txt` de chaque site est consulté : si le chemin de départ y est interdit,
  la collecte est refusée et l'erreur tracée.
- User-Agent identifiable (`JobOffersCollector/1.0`), `Accept-Language: fr`.
- Aucune API externe obligatoire, aucun LLM, aucun n8n.

## Dépannage

| Symptôme | Solution |
| --- | --- |
| « Le crawler n'a produit aucun résultat » | Vérifiez Node : `node -v` ; si Node n'est pas dans le PATH du serveur web, fixez `CRAWLER_NODE_BINARY=/usr/bin/node` dans `.env` |
| `Executable doesn't exist … playwright install chromium` | `cd crawler && npx playwright install chromium` |
| Offres importées mais salaires vides | Le sélecteur `salary` ne remonte pas de montant : ajustez le sélecteur/regex ; une mention vague reste NULL par conception |
| Page de résultats vide (`Aucune offre détectée`) | Le `list.container` ne correspond plus au site : inspectez la page et corrigez les sélecteurs |
| La planification ne s'exécute pas | Le cron `schedule:run` n'est pas installé (voir ci-dessus) ; consultez `php artisan schedule:list` |
