<?php

/*
 * Facts about where the platform runs, shown on the public « Sécurité et
 * données » page (9.1). Only what is really set up: each line stays hidden
 * until its value is filled in (check them in the Laravel Cloud dashboard).
 */
return [
    // Host and data region, e.g. "Laravel Cloud" and "Union européenne (Francfort)".
    'hosting_provider' => env('SITE_HOSTING_PROVIDER'),
    'hosting_region' => env('SITE_HOSTING_REGION'),

    // How many days the database backups are kept (the plan's retention).
    'backup_days' => env('SITE_BACKUP_DAYS') ? (int) env('SITE_BACKUP_DAYS') : null,

    /*
     * Contact (9.9), in the public site's header and footer and on /contact.
     * WhatsApp and phone stay hidden until set. Contact-form messages go to
     * contact_email (or, unset, to MAIL_FROM_ADDRESS), the visitor as reply-to.
     */
    // International number, digits only, e.g. 212612345678 (opens wa.me/212612345678).
    'whatsapp' => preg_replace('/\D+/', '', (string) env('SITE_CONTACT_WHATSAPP')) ?: null,
    // As shown and dialled, e.g. "+212 6 12 34 56 78".
    'phone' => env('SITE_CONTACT_PHONE') ?: null,
    'contact_email' => env('SITE_CONTACT_EMAIL') ?: null,
];
