<p align="center">
  <img src=".github/readme/banner.svg" alt="TrackShip 2 — site" width="100%">
</p>

> Site vitrine de TrackShip 2.

![HTML](https://img.shields.io/badge/HTML-0B1A2A?style=flat-square&labelColor=0B1A2A&color=1E3A52) ![PHP](https://img.shields.io/badge/PHP-0B1A2A?style=flat-square&labelColor=0B1A2A&color=1E3A52) ![DOCKER](https://img.shields.io/badge/DOCKER-0B1A2A?style=flat-square&labelColor=0B1A2A&color=1E3A52)

**Statut** — 🔴 Conteneur arrêté — le domaine répond encore mais l'application ne tourne plus

---

# TrackShip 2 — site

## Le problème

Même rôle que la vitrine de la première version, avec en plus le géocodage nécessaire pour situer une zone de surveillance.

## Ce que fait le projet

- Une page de présentation de la deuxième version
- Un proxy EuRIS côté serveur
- Un proxy de géocodage, pour convertir une adresse en coordonnées sans exposer de clé

## Structure

`index.html` · `api/euris-proxy.php` · `api/geocode-proxy.php` · `assets/` · `Dockerfile`

## Lancer le projet

`docker build -t trackship2-site . && docker run -p 8080:80 trackship2-site`.

---

<sub>Développé par **Bakari Abidina** · [bakabi.fr](https://bakabi.fr)</sub>
