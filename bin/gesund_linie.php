<?php
/* Angaben fuer den Healthcheck (bin/healthcheck, gesund.php). */
return array(
    'name' => 'Zigbee2MqttNG',
    'bibliothek' => 'htmlauth/zng_gesund.php',
    'lage' => 'zng_gesund_lage',
    'takt' => array(),
    'konfig' => array('service.json' => '.backup.service.json', 'mqtt.json' => '.backup.mqtt.json'),
    'sdk' => true,
);
