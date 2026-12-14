<?php

/*
| Production monitoring (phase 9). See docs/deployment.md, "Monitoring".
*/
return [
    // Called by the scheduler every five minutes; the monitoring service
    // alerts when the calls stop. Empty: no heartbeat.
    'heartbeat_url' => env('M3EEN_HEARTBEAT_URL'),
];
