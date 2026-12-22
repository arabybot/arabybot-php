# ArabyBot WhatsApp Notifications for FOSSBilling

**Version 0.9.0, beta.** The module is tested on a real database with FOSSBilling's table names, but with stand-ins for FOSSBilling's own classes: it has not yet been confirmed on a live FOSSBilling installation. Try it on a test installation first, and tell us what you find: support@arabybot.com.

Writes to your clients on WhatsApp from your own official number: invoices, reminders, payments, services, domains about to expire and answered tickets. In Arabic or English, by the client's language.

- Setup guide: [English](https://arabybot.com/integrations/fossbilling?lang=en) · [العربية](https://arabybot.com/integrations/fossbilling)
- The API behind it: https://arabybot.com/developers

## Needs

- FOSSBilling 0.8 and PHP 8.3 or later
- FOSSBilling's cron running every five minutes
- An [ArabyBot](https://arabybot.com/?lang=en) account with an official WhatsApp number and a send key (Developer tools)

The module is free. You pay for your ArabyBot plan, and Meta's price for template messages.

## Install

1. Download the [ZIP](https://arabybot.com/downloads/arabybot-fossbilling-0.9.0.zip), or take this folder, and put it in FOSSBilling's `modules` folder, named `Arabybot`.
2. In the admin area, open **Extensions** and activate **ArabyBot WhatsApp Notifications**.
3. Open **Extensions**, **ArabyBot WhatsApp**, and paste your key.
4. For each message you want, make its template in ArabyBot. The ready text, in Arabic and English, is under the message. Give it the name written there and it is chosen by itself once Meta approves it.
5. Send a test to your own number, then turn the message on.

## The messages

| Message | When it goes |
|---|---|
| New invoice | when an invoice is approved |
| Invoice reminder | 3 and 1 days before the due date, or the days you choose |
| Overdue invoice | 1 and 5 days after it, or the days you choose |
| Payment received | when an invoice is paid |
| Service activated, renewed, suspended, running again | when the order changes |
| Domain about to expire | 30, 7 and 1 days before, or the days you choose |
| Ticket answered | when your staff reply |

Every message is off until you turn it on.

## Good to know

- **Nothing waits for WhatsApp.** An event adds a row to a queue and the cron sends it, so an order or a payment never slows down. If the connection drops, the message is tried again, and it is dropped after 36 hours.
- **Clients who have paid are not chased.** The invoice, service or domain is read again at the moment of sending. When the message is no longer true, it is not sent, and the log says why.
- **A message never arrives twice.** Each one has a single reference in both systems.
- **Hours.** Invoices, reminders, suspensions and expiry notices wait for the hours you set. A payment receipt or a ticket answer goes at once.
- **Consent.** Choose one of your client custom fields, and only clients who answered "yes" there get messages.
- **What leaves your server:** the client's WhatsApp number and the values in the template. The log keeps the event, the client's number in the system, the status and the time, without the message's text.
- Templates with a picture, a file or a changing button link are not supported yet.

## Tests

`php tests/run.php`

## Licence

MIT. Made by [ArabyBot](https://arabybot.com/?lang=en), not by the FOSSBilling team.
