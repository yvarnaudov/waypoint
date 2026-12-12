<?php

return [
    /*
     | Off (the default): the site is one organization. Everyone belongs to it and the interface never mentions it.
     | On: many organizations share the site. People join one through a join link or an organizer, can belong to
     | several, and choose which one they are working in.
     */
    'multi' => (bool) env('WAYPOINT_MULTITENANT', false),

    /* The organization every account and competition belongs to while multi is off, created on first use. */
    'default_organization' => env('WAYPOINT_ORGANIZATION', 'Waypoint'),
];
