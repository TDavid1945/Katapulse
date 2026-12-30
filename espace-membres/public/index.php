<?php
// Seul fichier exécuté par le serveur web. Tout le reste est dans ../prive, hors du site.
if (PHP_SAPI === 'cli-server' && preg_match('~^/(style\.css|logo\.svg|favicon\.png)$~', $_SERVER['REQUEST_URI'])) return false;
require dirname(__DIR__) . '/prive/app.php';
