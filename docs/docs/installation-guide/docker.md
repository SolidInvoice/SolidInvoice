---
title: Install SolidInvoice with Docker
sidebar_label: Docker
description: Run SolidInvoice as a Docker container, optionally alongside a database via Docker Compose.
sidebar_position: 6
---

# Install SolidInvoice with Docker

The official Docker image runs the same self-contained build used in the [quick install](./quick-install.mdx). Multi-architecture images are published — Docker pulls the right one for your host automatically.

## System requirements

- [Docker](https://www.docker.com/get-started/) installed on the host.
- [Docker Compose](https://docs.docker.com/compose/) if you want to use the bundled compose example.

## Quick start

```bash
docker run -d -p 8765:8765 -v solidinvoice_data:/etc/solidinvoice solidinvoice/solidinvoice
```

The application starts on `http://127.0.0.1:8765`. Continue with the [first-run wizard](./system-installation.md).

:::tip
Change `8765` on the left side of the `-p` flag to expose SolidInvoice on a different host port (e.g. `-p 80:8765`).
:::

## Docker Compose

For a complete stack (app + database), use a `docker-compose.yml` like the one shipped with the repository:

```yaml title="docker-compose.yml"
services:
  db:
    image: "mysql:8.0"
    volumes:
      - db_data:/var/lib/mysql
    restart: always
    environment:
      MYSQL_DATABASE: solidinvoice
      MYSQL_ALLOW_EMPTY_PASSWORD: 1
  app:
    image: "solidinvoice/solidinvoice:latest"
    depends_on:
      - db
    ports:
      - "8765:8765"
    restart: always
    volumes:
      - app_data:/etc/solidinvoice

volumes:
  db_data: {}
  app_data: {}
```

Bring it up:

```bash
docker compose up -d
```

:::warning
The example above uses an empty MySQL root password for simplicity. Set `MYSQL_ROOT_PASSWORD` and `MYSQL_PASSWORD` (and use `MYSQL_USER`) before running this in production.
:::

## Persisting data

Mount a volume (or bind mount) at `/etc/solidinvoice` so application data survives container restarts and image upgrades:

```bash
docker run -d -p 8765:8765 -v solidinvoice_data:/etc/solidinvoice solidinvoice/solidinvoice
```

## Run as a non-root user

The container runs as root by default. To run it as a non-root user instead, use user and group ID `1000` (available from SolidInvoice 3.2.0):

```bash
docker run -d -p 8765:8765 --user 1000:1000 -v solidinvoice_data:/etc/solidinvoice solidinvoice/solidinvoice
```

With Docker Compose, add `user` to the `app` service:

```yaml title="docker-compose.yml"
  app:
    image: "solidinvoice/solidinvoice:latest"
    user: "1000:1000"
```

A new volume works without further steps. If you use a bind mount, the folder on the host must belong to user ID `1000`.

### Switch an existing install

The files of an existing install belong to root, so change their owner before you add the `user` option:

1. Back up the volume.
2. Stop the container.
3. Change the owner of the files. Replace `solidinvoice_data` with the name of your volume, which `docker volume ls` shows:

   ```bash
   docker run --rm -v solidinvoice_data:/data alpine chown -R 1000:1000 /data
   ```

4. Start the container again with the `user` option.

## Image source

Pull from [Docker Hub](https://hub.docker.com/r/solidinvoice/solidinvoice).

:::info
Recurring tasks and async work (email sending) run automatically inside the container — no separate cron job or messenger consumer to set up.
:::

## Update

```bash
docker pull solidinvoice/solidinvoice:latest
docker compose up -d   # or `docker stop` + `docker run` again
```

## Further reading

- [Self-host invoicing software with Docker](https://solidinvoice.co/blog/self-host-invoicing-software-docker)
- [Open source invoicing](https://solidinvoice.co/open-source)
