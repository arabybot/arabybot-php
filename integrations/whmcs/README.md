# ArabyBot WhatsApp for WHMCS

A WHMCS addon that writes to your clients on WhatsApp about invoices, renewals, domains, services and support tickets. Messages leave from your own number on the official WhatsApp Business API, through your [ArabyBot](https://arabybot.com/integrations/whmcs?lang=en) account.

**Version 0.9.0, beta.** It is tested against a database with WHMCS's table names and a pretend ArabyBot, and has not yet been confirmed on a live WHMCS installation. Try it on a test installation first, and write to support@arabybot.com about anything that looks wrong.

## The messages

| Message | When it goes |
| --- | --- |
| New invoice | WHMCS creates the invoice |
| Invoice reminder | WHMCS sends its reminder before the due date |
| Overdue invoice | WHMCS sends its first, second or third overdue notice |
| Payment received | The invoice is paid |
| Service activated, suspended, running again | The module command succeeds |
| Domain registered, renewed, transferred | The registrar module succeeds, or the transfer completes |
| Domain about to expire | 30, 7 and 1 days before (you choose the days) |
| Support ticket answered | An admin replies |

Each one is off until you turn it on.

## Requirements

- WHMCS 8 or later, PHP 7.2 or later with cURL
- The WHMCS cron running every five minutes
- An ArabyBot plan with Developer Tools, and your own WhatsApp number connected to it

## Install

1. Unzip and copy the `modules` folder into your WHMCS folder.
2. In **Configuration > System Settings > Addon Modules**, activate **ArabyBot WhatsApp** and give your admin role access.
3. In the ArabyBot dashboard, open **Developer Tools**, create a key and paste it in the module's settings.
4. Open **Addons > ArabyBot WhatsApp**. Under each message there is a ready text in Arabic and English. Make a Utility template with it in ArabyBot, give it the name shown there, and wait for Meta's approval, which is often quick.
5. Come back to the page: the template is already chosen. Tick the message, save, and send yourself a test.

Your own templates work too. Choose which value goes into `{{1}}`, `{{2}}` and so on. Templates with a picture, a file or a changing button link cannot be used yet.

## How it behaves

- **WHMCS is never slowed down.** An event only adds a row to a table. The cron sends the messages, for up to 45 seconds a run.
- **What it says is current.** Values are read at the moment of sending. An invoice that was paid in the meantime is not chased.
- **No message goes twice.** Every message has one reference, in WHMCS and at ArabyBot. When WhatsApp stops answering in the middle, the message is marked *Unconfirmed* and is not repeated.
- **Hours.** Invoices, reminders, suspensions and expiry notices wait for the hours you set. A payment receipt, a new service or a ticket answer goes at once.
- **Trouble.** With no connection it tries again after 5, 10, 20 and 40 minutes, then every hour. A message older than 36 hours is dropped.
- **Consent.** WhatsApp asks businesses to message only people who agreed. Add a tick box to your client custom fields and write its name in the settings: clients who did not tick it get nothing.
- **Language.** Clients whose WHMCS language is Arabic get the Arabic template. The others get the other one.

## What is sent and kept

ArabyBot receives the client's phone number and the values in the template, and passes them to WhatsApp. The module keeps a log with the event, the client's number in WHMCS, the status and the time. It does not keep the text or the phone number. Deactivating the module removes its settings and tables.

## Cost

The addon is free, under the MIT licence. Messages use your ArabyBot plan and Meta's own price for template messages.

## Tests

```
php tests/run.php /path/to/vendor/autoload.php
```

It needs PHP 8.3, SQLite and any project that has `illuminate/database`.
