<?php
declare(strict_types=1);

// Load Composer autoloader
$autoload = __DIR__ . '/../vendor/autoload.php';
if (!file_exists($autoload)) {
    http_response_code(500);
    die('Folder vendor/ belum ditemukan. Jalankan "composer install" di direktori proyek InvenTrack_ITCentre.');
}
require_once $autoload;

use MongoDB\Client;
use MongoDB\Database;
use MongoDB\Driver\Session;

// Konfigurasi koneksi MongoDB (bisa ditimpa lewat environment variable)
$mongoUri = getenv('MONGODB_URI') ?: 'mongodb://127.0.0.1:27017';
$mongoDbName = getenv('MONGODB_DB') ?: 'inventrack_ITCentre_db';

function getMongoClient(): Client
{
    static $client = null;
    if ($client === null) {
        global $mongoUri;
        $client = new Client($mongoUri);
    }
    return $client;
}

function getDB(): Database
{
    static $db = null;
    if ($db === null) {
        global $mongoUri, $mongoDbName;
        $db = getMongoClient()->selectDatabase($mongoDbName);
    }
    return $db;
}

function startMongoSession(): Session
{
    return getMongoClient()->startSession();
}

// Konfigurasi base URL otomatis agar link konsisten dari root maupun folder /admin
function baseUrl(string $path = ''): string
{
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    if (substr($scriptDir, -6) === '/admin') {
        $root = substr($scriptDir, 0, -6);
    } else {
        $root = $scriptDir;
    }
    $root = rtrim($root, '/');
    return ($root === '' ? '' : $root) . '/' . ltrim($path, '/');
}
