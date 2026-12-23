# Run with Docker

1. Build and start:
   ```powershell
   docker compose up -d --build
   ```

2. Open the app:
   `http://localhost:8080`

3. Configure SMTP **last** in "Parametres" and use "Enregistrer et tester l'envoi".

## Network modes
- Default (`docker-compose.yml`): bridge with `8080:8080`. When the Windows host is on the HQ LAN or connected to OpenVPN, the container reaches private store IPs through the Grandstream site-to-site VPN.
- Host networking (inherits host routes/VPN directly):
  ```powershell
  docker compose -f docker-compose.yml -f docker-compose.host.yml up -d --build
  ```
  Then open `http://localhost:8080` (no port mapping in host mode).

## Schedule (container cron, Africa/Casablanca)
- Every minute: heartbeat `app/data/cron_heartbeat.json`.
- Every hour at `:00`: compteur health, pointeuse health, network diagnostics; at `21:00` also full extraction.
- Daily at `03:05`: SQLite backup (14 archives) + data pruning (30 days by default).

## Notes
- Data persisted in `./app/data`, `./app/logs`, `./app/output`.
- `variables.php`, `function.php` and `getData.php` are mounted read-only in spirit and never modified.
- Manual UI actions: "Tout lancer", "Diagnostic reseau / VPN", "Sauvegarder maintenant".
- Manual CLI: `docker compose exec compteur-pointeuse-monitor php /app/run.php --all`
- Healthcheck: `docker inspect --format '{{.State.Health.Status}}' compteur-pointeuse-monitor`
