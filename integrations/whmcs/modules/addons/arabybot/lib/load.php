<?php

foreach (['ApiException', 'Api', 'Events', 'Settings', 'Store', 'Phone', 'Values', 'Queue', 'AdminPage'] as $file) {
    require_once __DIR__ . '/' . $file . '.php';
}
