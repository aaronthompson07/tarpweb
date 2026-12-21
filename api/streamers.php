<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/live.php';

tarp_send_json(tarp_streamers());
