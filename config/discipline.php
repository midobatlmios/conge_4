<?php

/*
 * Disciplinary procedure (roadmap 7.5), from the Moroccan Labour Code
 * (loi 65-99, consolidated text on adala.justice.gov.ma, read 2026-12-23).
 */
return [
    // Art. 62: the employee is heard at most this many days after the facts were found
    // out. Required for a 2nd / 3rd reprimand and a suspension (art. 37, 3° and 4°).
    'hearing_days' => 8,

    // Art. 63: the written decision reaches the employee within 48 hours.
    'notification_days' => 2,

    // Art. 37: a suspension (mise à pied) lasts at most 8 days.
    'suspension_max_days' => 8,

    // Art. 38: sanctions are graduated « dans l'année ».
    'history_months' => 12,
];
