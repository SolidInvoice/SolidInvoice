---
title: How to install SolidInvoice
sidebar_label: Installation Guide
description: "Choose how to install SolidInvoice: quick install, Homebrew, Docker, distribution package, or from source."
sidebar_position: 1
---

# How to install SolidInvoice

SolidInvoice runs anywhere you can run a binary, a Docker container, or PHP. Pick the method that fits your environment — each path below is self-contained, so you only follow the steps that apply to it.

:::tip[Don't want to host it yourself?]
The [hosted version of SolidInvoice](https://solidinvoice.co) takes care of installation, updates, backups, and SSL. It has a Free plan, and paid plans start at $9/month ([see pricing](https://solidinvoice.co/pricing)). Sign up and skip this guide entirely.
:::

## Pick an install method

| If you want to… | Use this |
| --- | --- |
| Get running in under a minute, no PHP or webserver setup | [Quick install](./quick-install.mdx) **(recommended)** |
| Install from a package manager on macOS or Linux | [Homebrew](./homebrew.md) |
| Install natively on Debian, Ubuntu, RHEL, Fedora, or Alpine | [Linux packages](./linux-packages.mdx) |
| Run SolidInvoice in an LXC container on a Proxmox VE host | [Proxmox VE](./proxmox.md) |
| Run SolidInvoice as a container alongside your other services | [Docker](./docker.md) |
| Deploy to a Kubernetes cluster | [Helm](./helm.md) |
| Deploy to shared hosting, an existing webserver, or have full control over the stack | [Distribution package](./distribution-package/index.mdx) |
| Hack on the source or contribute back upstream | [Git (advanced)](./git.md) |

After installing, finish setup with the [first-run wizard](./system-installation.md).
