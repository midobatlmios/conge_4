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
];
