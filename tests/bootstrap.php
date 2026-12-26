<?php
/** The tests run inside the WordPress of compose.yaml with the plugin active: real options, blocks and REST routes; only Inkmate is faked. */
$_SERVER['HTTP_HOST']   = 'localhost:8097';
$_SERVER['REQUEST_URI'] = '/saison/';
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require __DIR__ . '/PluginTestCase.php';
switch_to_locale( 'de_DE' );
