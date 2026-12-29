<?php

/*
 * Programme defaults for Syria operations. Override per environment without changing code.
 */
return [
    // Dashboards, due dates and default report months use this zone (Damascus = UTC+3, no DST).
    'timezone' => env('BEACON_TIMEZONE', 'Asia/Damascus'),
];