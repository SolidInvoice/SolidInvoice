---
title: Buying add-ons
description: Remove the SolidInvoice branding from a self-hosted installation by buying the Remove Branding add-on.
sidebar_position: 6
---

# Buying add-ons

Buy, restore, manage and move the **Remove Branding** add-on on a self-hosted SolidInvoice installation.

:::info
Add-ons are for self-hosted installations only. On the hosted version of SolidInvoice there is no `Add-ons` menu: removing the branding is included in the plans that offer custom branding.
:::

## Open the Add-ons page

In the sidebar, open `System` and click `Add-ons`. Each add-on is shown as a card with its description, price and current status.

## Remove branding

The `Remove Branding` add-on is a yearly subscription. It is licensed per installation, so it applies to every company on the installation.

It removes the "Powered by SolidInvoice" branding from invoices, quotes, receipts, emails and the client portal. The admin screens are not changed.

The old `Hide Powered by` company setting no longer exists. Branding is now controlled only by this add-on.

## Buy an add-on

1. On the `Remove Branding` card, click `Buy`.
2. Complete the payment on the payment page. You are sent back to SolidInvoice afterwards.
3. SolidInvoice shows an "Activating your license" page while it confirms the payment. This usually takes a few seconds.

If activation takes longer than usual, you do not need to pay again. A background job finishes the activation within 12 hours, so the installation needs its [cron job or background worker](../installation-guide/distribution-package/cron-job-setup.md) running.

After activation, the card shows an `Active` badge and your license key prefix. The full license key is emailed to you; keep that email.

## Manage your subscription

Click `Manage subscription` to open the billing portal, where you can cancel, change your payment method and download invoices.

After you cancel, the branding returns once the subscription ends. SolidInvoice re-checks your license daily, and keeps working offline for up to 7 days.

## Restore a purchase

Use this after reinstalling SolidInvoice or moving to a new server.

1. On the `Add-ons` page, expand `Restore a purchase`.
2. Paste the license key from your purchase email into `License key`.
3. Click `Restore`.

## Move to a new server

1. On the old installation, open `System` > `Add-ons` and click `Remove` next to the license key. This frees the activation.
2. On the new installation, [restore the purchase](#restore-a-purchase) with your license key.

:::note
If the old server is already gone, restore the key on the new server anyway. If it reports that the license is in use, contact support to free the old activation.
:::

## Troubleshooting

### This license is in use on another installation

The card shows `Activation limit reached`. The license is already active on as many installations as it allows. Click `Remove` next to the key on the other installation, then restore it here. If you no longer have access to that server, contact support to free the old activation.

### Subscription inactive

The card shows `Inactive`. The subscription was cancelled or has ended, or a payment failed. Click `Manage subscription` to renew it or fix the payment method, or click `Buy` to purchase it again.

### I paid but the card still shows "Activating"

Payment confirmation can take a moment. Reload the `Add-ons` page after a few minutes. If it is still activating, make sure the [cron job or background worker](../installation-guide/distribution-package/cron-job-setup.md) is running, as the background job activates the license within 12 hours. You do not need to pay again.

### The Add-ons page is slow or says the licensing service is unavailable

The page contacts the SolidInvoice licensing service. Check that your server can make outgoing HTTPS connections and try again in a few minutes. An existing active license keeps working while the service is unreachable, for up to 7 days.
