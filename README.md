# Monitoring Compteurs & Pointeuses

Application Dockerisee React + PHP + SQLite pour :
- extraire les **compteurs** chaque jour (fenetre des 7 derniers jours),
- verifier les **pointeuses** (connectivite TCP + tentative d'extraction des pointages),
- controler la disponibilite horaire des compteurs et pointeuses,
- envoyer une alerte **email (SMTP)** quand un device est KO (et optionnellement un mail de retour OK),
- suivre l'etat UP/DOWN, les chemins reseau (VPN HQ / IP publique), les tendances et les installations.

> La logique d'extraction compteur existante est conservee : `variables.php`, `function.php` et `getData.php` ne sont pas modifies. Les compteurs supplementaires sont fusionnes uniquement via `merge_custom_compteurs()` dans `app/common.php`.

## Structure
- `index.php` : routeur web (sert l'API et le build React `frontend/dist`)
- `api.php` : API JSON (auth, statut, logs, alertes, reglage, runs, diagnostics, sauvegardes, exports CSV)
- `run.php` : point d'entree CLI (`--all`, `--compteur`, `--pointeuse`, `--compteur-health`, `--pointeuse-health`, `--network-check`, `--test-mail`)
- `config.php` : configuration par defaut
- `config.local.php.example` : modele pour `config.local.php` (SMTP / mot de passe)
- `variables.php` / `function.php` / `getData.php` : scripts compteur originaux (inchanges)
- `app/common.php` : chargement config + SQLite + fusion compteurs
- `app/Database.php` : schema SQLite, migrations et requetes
- `app/Auth.php` : authentification SQLite et limitation des tentatives de connexion
- `app/Network.php` : classification VPN/public, sondes TCP, diagnostic reseau, heartbeat cron, suppression des faux KO
- `app/backup.php` : sauvegarde SQLite (VACUUM INTO) + rotation et purge des donnees
- `app/compteur_runner.php` / `app/compteur_health.php` : extraction et controle horaire compteurs
- `app/pointeuse_runner.php` / `app/ZKTecoClient.php` : verification, extraction et client ZKTeco
- `app/Mailer.php` : envoi SMTP simple (STARTTLS/SSL)
- `docker/entrypoint.sh` / `docker/cron_run.sh` : demarrage et planification dans le conteneur
- `docker-compose.yml` : lancement standard avec port `8080`
- `docker-compose.host.yml` : surcharge optionnelle `network_mode: host`
- `frontend/` : interface React/Vite (theme violet)
- `scripts/` : scripts PowerShell (`start.ps1`, `run_daily.ps1`, `run_hourly.ps1`)
- `app/data/` : `monitor.sqlite`, sauvegardes, cache diagnostique, registre et etats JSON legacy
- `app/logs/` / `app/output/` : journaux et sorties

## Demarrage
Voir `DOCKER.md` (recommandee) ou `scripts/start.ps1` en local.

## Comportement des alertes
- Un device passe **OK -> KO** : mail d'alerte envoye.
- Device reste KO : rappel max toutes les `alerts.repeat_offline_minutes` (60 min par defaut).
- Device passe **KO -> OK** : mail de retour si `alerts.notify_recovery=true`.
- `alerts.suppress_when_network_down=true` (defaut) : aucune alerte KO pour les appareils du chemin dont le diagnostic reseau indique `vpn_off` ou `public_off`, afin d'eviter les faux KO quand OpenVPN ou le port forwarding est coupe.
- Acquisition manuelle des alertes depuis la page Journaux.

## Donnees et retention
- SQLite est la source de verite (`app/data/monitor.sqlite`); les fichiers JSON legacy sont encore ecrits pour compatibilite.
- Sauvegarde automatique quotidienne a `03:05` (`VACUUM INTO`, 14 archives conservees) + bouton « Sauvegarder maintenant ».
- Purge quotidienne a `03:05` des `runs`, `alerts` et sorties `app/output/` de plus de `alerts.retention_days` (30 jours par defaut) + bouton « Nettoyer anciennes donnees ».
- Structure de sortie compteur : `app/output/compteur/AAAA-MM/AAAA-MM-JJ/compteurs.txt` + `compteurs_KO.txt` (une seule extraction conserve par jour, la derniere), regroupee par mois et annee ; `app/output/compteur/latest/` contient toujours le fichier consomme par l'ERP.
- Explorateur de fichiers dans l'UI (« Fichiers / Sorties ») : compteurs uniquement, navigation par mois/jour, apercu et telechargement des fichiers.
- Exports CSV (UTF-8 BOM, separateur `;`) : `devices`, `runs`, `alerts`, `registry`.

## Securite
- Authentification SQLite avec roles/permissions et limitation de connexion (5 echecs -> 15 min de blocage).
- En-tetes de securite (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Cache-Control`), pas de CORS wildcard.
- SMTP reste a configurer en dernier via l'onglet Parametres. Pour HTTPS, placer un reverse proxy (Caddy/nginx) devant le conteneur.
