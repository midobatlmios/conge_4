<?php

/*
| Training (roadmap 7.2). The OFPPT / CSF rules (contrats spéciaux de
| formation) are set by OFPPT and change: the deadline below comes from
| consultants' guides, not from an official text. Check it with OFPPT's CSF
| unit. The app never computes the refund: HR enters the expected amount.
*/

return [
    // A session's refund request is due by this day (MM-DD) of the following year.
    'refund_deadline' => '04-30',
];
