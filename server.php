<?php

/**
 * Routeur pour le serveur PHP intégré (tests locaux sans artisan serve).
 *
 * Usage : php -S 127.0.0.1:8010 -t public server.php
 * (équivalent de « php artisan serve » ; sert les fichiers statiques
 * de public/ et route tout le reste vers index.php).
 */

$uri = urldecode((string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/'));
$file = ($_SERVER['DOCUMENT_ROOT'] ?? __DIR__.'/public').$uri;

if ($uri !== '/' && is_file($file)) {
    // Fichier statique servi directement par le serveur intégré.
    return false;
}

require ($_SERVER['DOCUMENT_ROOT'] ?? __DIR__.'/public').'/index.php';
