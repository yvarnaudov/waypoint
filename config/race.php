<?php

return [
    /*
     | Scans made offline are queued on the phone and uploaded later with the time they were made. A scan older than
     | this is refused: the longer the window, the longer a phone could sit on a backdated scan, so keep it modest.
     */
    'max_offline_minutes' => (int) env('RACE_MAX_OFFLINE_MINUTES', 180),

    /* A phone clock may run slightly ahead of the server; a scan this far in the future is clamped to "now". */
    'clock_tolerance_seconds' => (int) env('RACE_CLOCK_TOLERANCE_SECONDS', 30),

    /* How much of the phone's reported GPS error is forgiven when checking a geofence. Capped so a phone cannot claim a huge error to get in from far away. */
    'max_gps_allowance_meters' => 100,

    /* A scan uploaded within this many seconds of being made is treated as live, not as an offline replay. */
    'live_scan_seconds' => 20,
];
