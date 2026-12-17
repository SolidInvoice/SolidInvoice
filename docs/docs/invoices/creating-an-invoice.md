---
title: Creating an invoice
description: "Create a new invoice in SolidInvoice: pick or add a client, add line items, taxes and discounts, then save it and send it to the client."
sidebar_position: 1
---

# Creating an invoice

To create a new invoice, go to `Invoices` in the sidebar and click `+ Create Invoice`, or use the global `+ Create` button at the top of the page.

![The invoice list with the Create Invoice button](/img/invoices/invoice-list.png)

## Choose a client

The first step is selecting who the invoice is for. SolidInvoice offers two modes:

- **Existing** — choose a client already in your contacts list from the dropdown.
- **NewClient** — create a new client on the spot by entering their name, contact name, and email address. The new client is saved to your contacts automatically.

![The create invoice form with NewClient mode selected, showing Client Name, First Name, Last Name, and Email fields](/img/invoices/create-invoice-new-client.png)

## Invoice details

With the client set, fill in the invoice header fields:

| Field | Required | Description |
| --- | --- | --- |
| **Invoice date** | Yes | The date the invoice is issued. Defaults to today. |
| **Payment terms** | Yes | When payment is due, such as `Net 30` or `Due on receipt`. Starts on the client's terms, or your company default. See [Payment terms](./payment-terms.md). |
| **Due Date** | No | Filled in from the payment terms. Choose the `Custom` term to set your own date or leave it blank. |
| **Invoice #** | Auto | Auto-generated from your ID settings. Click the pencil icon to change it for this invoice. |
| **Discount** | No | An invoice-wide discount — enter a value and choose `%` for a percentage or your currency symbol for a fixed amount. |

![The create invoice form showing the header fields and an empty line items section](/img/invoices/create-invoice-form.png)

## Line items

Every invoice needs at least one line item. The form starts with one blank row; click `+ Add Item` to add more.

Each line item has four fields:

| Field | Description |
| --- | --- |
| **Description** | What the service or product is. Supports multiple lines. |
| **Price** | The unit price. |
| **Qty** | The quantity. Defaults to `1`. Fractional quantities are supported to six decimal places, so you can bill part-hours, metered usage or weights exactly. |
| **Tax** | An optional tax rate to apply to this line. Tax rates are managed in `System` → `Taxes`. |

The **Total** column and the **Summary** panel on the right update in real time as you type.

:::info
Tax is applied per line item, not to the invoice as a whole. Different lines can carry different tax rates.
:::

## Terms and notes

Click **Terms & Notes** at the bottom of the form to expand this optional section.

![The Terms & Notes section expanded, showing Terms and Notes text areas](/img/invoices/create-invoice-terms-notes.png)

- **Terms & Conditions** — any conditions you want on the invoice, such as late fees or bank details. This text appears on the invoice and is visible to the client. To set *when* the invoice is due, use [Payment terms](./payment-terms.md).
- **Notes** — internal notes for your own records. Notes are **not** visible to the client and do not appear on the invoice or PDF.

## Saving the invoice

Click the dropdown arrow next to `Save as Draft` to see all save options:

![The save dropdown showing Save as Draft, Publish, and Save and Send options](/img/invoices/create-invoice-save-options.png)

| Option | What it does |
| --- | --- |
| **Save as Draft** | Saves the invoice without sending it. Status is set to **Draft**. You can edit and publish it later. |
| **Publish** | Saves and marks the invoice as **Pending**, ready to be paid. Does not send an email. |
| **Save and Send** | Saves, marks as **Pending**, and immediately emails the invoice to all contacts on the client. |

:::tip
Use **Save as Draft** while you're still working on an invoice. Use **Publish** or **Save and Send** when it's ready for the client.
:::

## Further reading

- [How to write an invoice](https://solidinvoice.co/blog/how-to-write-an-invoice)
- [What is a line item?](https://solidinvoice.co/glossary/line-item)
