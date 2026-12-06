---
title: Buying design templates
description: Unlock a design template for invoices and quotes on a self-hosted installation, and move it to a new server.
sidebar_position: 7
---

# Buying design templates

Unlock a design template for one company on a self-hosted SolidInvoice installation.

:::info
Buying design templates is for self-hosted installations only. License keys are managed on the [Add-ons](./add-ons.md) page.
:::

## What you get

A template license is a one-time purchase. It unlocks one template for **one company**, including all future updates to that template. There are no subscriptions, refunds or transfers between companies.

If you run several companies and want the same template in each, buy it once per company.

## Preview a template

Open `Settings` > `Design` (`/settings?section=design`). Every template is listed with a live, full-quality preview that shows how an invoice looks in that design, using sample data rather than your own.

Templates your current company has not bought show a lock badge and a disabled radio button, with an `Unlock · <price>` link. If the price list cannot be reached, the link is shown without a price.

## Unlock a template

1. On `Settings` > `Design`, click `Unlock` on the template you want.
2. Check the confirmation page. It names the current company, shows the one-time price and explains that the template is unlocked for this company only, including future updates.
3. Click `Continue to checkout` and complete the payment.
4. You are sent back to `Settings` > `Design`. The template can now be selected.

Activation can take a moment. While SolidInvoice waits for the payment to be confirmed, it shows an "Activating your license" page. You do not need to pay again.

Select the template and save the settings. It is then used for PDFs, emails and the client portal.

## Use a template in another company

Switch to the other company and buy the template again. A license only applies to the company it was bought for.

## License keys

Every purchase gives you a license key. Keys are stored on your installation and listed on the [Add-ons](./add-ons.md) page, under the other license keys, each with a `Remove` button. An installation can store up to 100 keys.

## Move to a new server

1. On the old installation, open `System` > `Add-ons` and click `Remove` next to the license key.
2. On the new installation, select the **same company** the template was bought for.
3. Open `System` > `Add-ons`, expand `Restore a purchase`, paste the key into `License key` and click `Restore`.

:::note
A key that has never been tied to a company is tied to the company that is selected when you restore it. A key that already belongs to a company stays with that company.
:::

## If a license stops being valid

If the license is removed or becomes invalid, PDFs, emails and the client portal use the default template, without any warning. The setting is reset to the default the next time you save the `Design` settings.

## Troubleshooting

### This license is in use on another installation

The key is already active on another installation. Click `Remove` next to the key on the old installation, then restore it on the new one. If you no longer have access to the old server, contact support to free the old activation.

### My template went back to the default

The license is missing for the company you are using. Check which company is selected, and if the key is not listed on the `Add-ons` page, [restore it](./add-ons.md#restore-a-purchase) while that company is selected.

### No price is shown next to Unlock

SolidInvoice could not reach the price list. Check that your server can make outgoing HTTPS connections and try again later.
