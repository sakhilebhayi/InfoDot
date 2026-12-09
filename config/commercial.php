<?php

/*
|--------------------------------------------------------------------------
| Commercial mode (commercial readiness brief, C2)
|--------------------------------------------------------------------------
| Whether InfoDot takes money is decided by a platform administrator at /admin/platforms/commercial, kept in the audit
| trail, and read on the server before any payment starts. It is never set here: a deploy, a migration or an env value
| cannot switch payments on. The one setting below can only switch them OFF, whatever the administrator chose.
*/

return [
    // Emergency stop: true holds InfoDot in preparation mode (no new payment starts anywhere) until it is removed.
    'force_off' => (bool) env('COMMERCIAL_FORCE_OFF', false),

    // How old a signed read of the mode may be, in seconds.
    'signature_window' => 300,
];
