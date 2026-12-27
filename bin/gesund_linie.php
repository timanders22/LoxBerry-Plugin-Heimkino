<?php
/* Angaben fuer den Healthcheck (bin/healthcheck, gesund.php). */
return array(
    'name' => 'Heimkino',
    'bibliothek' => 'htmlauth/hk_lib.php',
    'lage' => 'hk_gesund_lage',
    'takt' => array('cron.01min'),
    'konfig' => array('heimkino.cfg' => '.backup.heimkino.cfg'),
);
