<?php

declare(strict_types=1);

namespace Box\Mod\Arabybot\Lib;

/**
 * What a client can be told about, with a ready text for each in Arabic and English.
 *
 * `fields` is the order of the values in the ready texts: {{1}} is the first one. `anytime` is for an answer to
 * something the client just did; the others wait for the hours in the settings.
 */
class Events
{
    /** Every value a message can carry, with the example Meta asks for when a template is made. */
    public const array FIELDS = [
        'first_name' => 'Sara',
        'full_name' => 'Sara Ali',
        'company' => 'Example Hosting',
        'invoice_number' => 'FB00042',
        'invoice_total' => '1,200.00 EGP',
        'invoice_due' => '05/01/2027',
        'invoice_link' => 'https://example.com/invoice/1a2b3c',
        'service' => 'Business Hosting',
        'service_due' => '05/01/2027',
        'service_link' => 'https://example.com/order/service/manage/42',
        'suspend_reason' => 'Unpaid invoice',
        'domain' => 'example.com',
        'domain_expiry' => '05/01/2027',
        'domain_days' => '7',
        'ticket_number' => '1042',
        'ticket_subject' => 'Email setup',
        'ticket_link' => 'https://example.com/support/ticket/1042',
        'client_area' => 'https://example.com/dashboard',
    ];

    public const array ALL = [
        'invoice_created' => [
            'about' => 'invoice', 'anytime' => false,
            'fields' => ['first_name', 'invoice_number', 'invoice_total', 'invoice_due', 'invoice_link'],
            'ar' => "أهلًا {{1}}،\nصدرت لك فاتورة جديدة رقم {{2}} بقيمة {{3}}، وموعد سدادها {{4}}.\nتفاصيل الفاتورة والدفع: {{5}}\nشكرًا لك.",
            'en' => "Hello {{1}},\nInvoice {{2}} for {{3}} is ready and is due on {{4}}.\nDetails and payment: {{5}}\nThank you.",
        ],
        'invoice_reminder' => [
            'about' => 'invoice', 'anytime' => false,
            'fields' => ['first_name', 'invoice_number', 'invoice_total', 'invoice_due', 'invoice_link'],
            'ar' => "أهلًا {{1}}،\nنذكّرك بالفاتورة رقم {{2}} بقيمة {{3}}، وموعد سدادها {{4}}.\nللدفع: {{5}}\nإذا كنت قد دفعت بالفعل فلا داعي لأي إجراء.",
            'en' => "Hello {{1}},\nA reminder that invoice {{2}} for {{3}} is due on {{4}}.\nPay here: {{5}}\nIf you have already paid, there is nothing to do.",
        ],
        'invoice_overdue' => [
            'about' => 'invoice', 'anytime' => false,
            'fields' => ['first_name', 'invoice_number', 'invoice_total', 'invoice_due', 'invoice_link'],
            'ar' => "أهلًا {{1}}،\nالفاتورة رقم {{2}} بقيمة {{3}} لم تُسدَّد بعد، وكان موعدها {{4}}.\nللدفع: {{5}}\nالسداد الآن يحافظ على استمرار خدمتك.",
            'en' => "Hello {{1}},\nInvoice {{2}} for {{3}} has not been paid. It was due on {{4}}.\nPay here: {{5}}\nPaying now keeps your service running.",
        ],
        'invoice_paid' => [
            'about' => 'invoice', 'anytime' => true,
            'fields' => ['first_name', 'invoice_number', 'invoice_total'],
            'ar' => "شكرًا {{1}}،\nاستلمنا دفعتك للفاتورة رقم {{2}} بقيمة {{3}}، ولا يلزمك أي إجراء آخر.",
            'en' => "Thank you {{1}},\nWe received your payment for invoice {{2}}, {{3}}. There is nothing else to do.",
        ],
        'service_active' => [
            'about' => 'order', 'anytime' => true,
            'fields' => ['first_name', 'service', 'service_link'],
            'ar' => "أهلًا {{1}}،\nتم تفعيل خدمتك: {{2}}.\nتدير خدمتك من هنا: {{3}}\nنتمنى لك التوفيق.",
            'en' => "Hello {{1}},\nYour service is active: {{2}}.\nManage it here: {{3}}\nWelcome aboard.",
        ],
        'service_renewed' => [
            'about' => 'order', 'anytime' => true,
            'fields' => ['first_name', 'service', 'service_due'],
            'ar' => "أهلًا {{1}}،\nتم تجديد خدمتك: {{2}}. موعد التجديد القادم {{3}}.\nشكرًا لك.",
            'en' => "Hello {{1}},\nYour service has been renewed: {{2}}. It renews next on {{3}}.\nThank you.",
        ],
        'service_suspended' => [
            'about' => 'order', 'anytime' => false,
            'fields' => ['first_name', 'service', 'client_area'],
            'ar' => "أهلًا {{1}}،\nتوقفت خدمتك مؤقتًا: {{2}}.\nراجع الفواتير المستحقة لإعادة تشغيلها: {{3}}\nنحن هنا إذا احتجت إلى مساعدة.",
            'en' => "Hello {{1}},\nYour service has been suspended: {{2}}.\nCheck the unpaid invoices to bring it back: {{3}}\nWe are here if you need help.",
        ],
        'service_back' => [
            'about' => 'order', 'anytime' => true,
            'fields' => ['first_name', 'service'],
            'ar' => "أهلًا {{1}}،\nعادت خدمتك إلى العمل: {{2}}. شكرًا لك.",
            'en' => "Hello {{1}},\nYour service is running again: {{2}}. Thank you.",
        ],
        'domain_expiring' => [
            'about' => 'domain', 'anytime' => false,
            'fields' => ['first_name', 'domain', 'domain_expiry', 'domain_days', 'service_link'],
            'ar' => "أهلًا {{1}}،\nينتهي تسجيل الدومين {{2}} يوم {{3}}، والأيام المتبقية: {{4}}.\nللتجديد: {{5}}\nالتجديد قبل هذا الموعد يحافظ على موقعك وبريدك.",
            'en' => "Hello {{1}},\nThe domain {{2}} expires on {{3}}. Days left: {{4}}.\nRenew it here: {{5}}\nRenewing before that date keeps your website and email working.",
        ],
        'ticket_answered' => [
            'about' => 'ticket', 'anytime' => true,
            'fields' => ['first_name', 'ticket_number', 'ticket_subject', 'ticket_link'],
            'ar' => "أهلًا {{1}}،\nرد فريق الدعم على تذكرتك رقم {{2}}: {{3}}.\nتقرأ الرد من هنا: {{4}}\nيسعدنا خدمتك.",
            'en' => "Hello {{1}},\nOur support team answered your ticket {{2}}: {{3}}.\nRead the answer here: {{4}}\nWe are glad to help.",
        ],
    ];

    /** The name to give the ready template in ArabyBot: the module picks it by itself. */
    public static function templateName(string $event): string
    {
        return 'fossbilling_' . $event;
    }
}
