---
title: In-app notifications and the notification feed
description: What the SolidWorx notification feed is, exactly and exactly what your install sends to it.
sidebar_position: 10
---

# In-app notifications and the notification feed

Signed-in users see a bell in the top bar. It lists notices for them, such as security notices, new releases and product news. Each user can dismiss a notice; dismissing it hides it for that user only. Urgent notices also show as a banner at the top of every page until dismissed. Every notice a user was ever shown stays on the **Notifications** page (`/notifications`), which also shows a **Support ID** you can quote when you contact support.

## Where the notices come from

Every 4 hours, your install asks the SolidWorx notification feed (`https://notifications.solidworx.co`) for new notices. The feed decides which notices your install gets, for example a security notice for the version you run. Notices are stored in your database, so pages never wait on the feed.

Every response is signed by SolidWorx and checked before anything is stored. Links in a notice can only point to `solidworx.co`.

When a newer version of SolidInvoice is released, the bell shows "Version X is available" with a link to the release notes. It goes away once you upgrade.

## What your install sends

Each sync sends anonymous facts only. It never sends names, email addresses, domains, counts of clients or invoices, or any of your data.

| Fact | Example | What it is |
|---|---|---|
| `app_id` | `solidinvoice` | The product |
| `install_id` | `0193…` | A random id created when SolidInvoice was installed. It is not derived from anything about you |
| `app_version` | `3.2.0` | Your SolidInvoice version |
| `platform_version` | `1.4.0` | The version of the framework SolidInvoice is built on |
| `php_version` | `8.4` | PHP's major and minor version |
| `deployment` | `docker` | `docker`, or `bare` for any other install |
| `app_mode` | `self-hosted` | Always `self-hosted` on your own install |
| `installed_at` | `1764000000` | When SolidInvoice was installed, as a Unix timestamp |

For each company in your install, it also sends the company's random id and its country code, such as `ZA`, if one is set in the company settings.

The feed can't be turned off. Security notices and releases have to reach every install.

:::info
If your server can't reach `https://notifications.solidworx.co`, the sync logs a warning every 4 hours and keeps running. Everything else works as normal, and the bell still shows notices from your own install.
:::

## How the sync runs

The sync is a scheduled task. It runs in the same background worker as recurring invoices and reminders, so there is nothing extra to set up:

- The [quick install](./quick-install.mdx), [Docker](./docker.md), [Helm](./helm.md) and Linux packages run the worker for you.
- On a [distribution package](./distribution-package/index.mdx) install, the worker you set up in [Cron job setup](./distribution-package/cron-job-setup.md) runs it.

To fetch notices right now, for example after first setup:

```bash
php bin/console platform:notifications:sync
```

It prints how many notices were added or removed, or why nothing was fetched.
