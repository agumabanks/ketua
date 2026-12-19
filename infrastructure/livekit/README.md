# Self-hosted media

KETUA uses a dedicated LiveKit process, with signaling through the existing TLS virtual host. The media process must never share its signing key with mobile clients. Laravel issues two-minute room-scoped audience or host JWTs after admission checks. Audience tokens cannot publish tracks or data.

Private runtime configuration is `/var/lib/ketua-secrets/livekit.json`. Never commit runtime keys. The public signaling URL is `wss://ketua.sanaa.co`; Nginx proxies `/rtc` to the loopback media API. ICE uses TCP 7881 and UDP 7882, per the official port reference: https://docs.livekit.io/transport/self-hosting/ports-firewall/ .

The legacy Agora screens are retained only for compatibility; new live entry points must use the self-hosted room screen. Do not enable legacy `KETUA_LIVE_ENABLED`.

Runtime setup also enables TURN/UDP on 3478 and limits media candidates to eth0. Public signaling tokens must not be written to access logs. Room auto-creation is disabled to prevent an ended-room token from recreating the room. `live:expire` runs through Laravel's existing minute scheduler and removes ineligible participants as well as expired rooms.

Operational checks:

```sh
systemctl is-active ketua-livekit
nginx -t
php8.2 orange_backend/artisan live:expire
php8.2 orange_backend/artisan route:list --path=live/rooms
```

The LiveKit binary release is pinned to 1.13.11. Archive checksum evidence is under `docs/audits/2026-11-03/self-hosted-live/`. Runtime keys must be generated outside this repository, readable only by the media service and Laravel runtime as appropriate. Keep the media administration API on loopback.
