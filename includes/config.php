<?php
// ============================================================
// STPFMS – Application Configuration
// Smart Tea Plantation & Multi-Factory Management System
// ============================================================

define('APP_NAME',    'Smart Tea Plantation & Multi-Factory Management System');
define('APP_SHORT',   'STPFMS');
define('APP_VERSION', '1.0.0');
define('APP_URL',     'http://localhost/Smart Tea Plantation Management System/frontend');
define('API_URL',     'http://localhost/Smart Tea Plantation Management System/backend/api');

// Database
define('DB_HOST', 'localhost');
define('DB_NAME', 'stpfms_db');
define('DB_USER', 'root');
define('DB_PASS', '');

// Upload paths
define('UPLOAD_PATH', __DIR__ . '/../assets/uploads/');
define('UPLOAD_URL',  APP_URL . '/assets/uploads/');

// Session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Timezone
date_default_timezone_set('Asia/Colombo');

// Error reporting
error_reporting(E_ALL);
ini_set('display_errors', 0);
