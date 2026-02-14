<?php
// includes/config.php

// Configuration Supabase
define('SUPABASE_URL', 'https://phmzhwsetedymwueamtv.supabase.co');
define('SUPABASE_ANON_KEY', 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJpc3MiOiJzdXBhYmFzZSIsInJlZiI6InBobXpod3NldGVkeW13dWVhbXR2Iiwicm9sZSI6ImFub24iLCJpYXQiOjE3NzEwMTAzNjgsImV4cCI6MjA4NjU4NjM2OH0.YIhCFtosWQemmGpJ7Wo_dbpa2rFhgGhbb9pDCm5DLcA');
define('SUPABASE_SERVICE_KEY', 'sb_secret_nfUqX0zgT3itvfL5iaH_Hw_PEnYHU5o');

// Configuration du site
define('SITE_NAME', 'Ngozistes du Royaume');
define('SITE_URL', 'http://localhost/collectif-website');
define('SITE_EMAIL', 'ngozisteduroyaume@gmail.com');

// Chemins
define('ROOT_PATH', dirname(__DIR__) . '/');
define('UPLOAD_PATH', ROOT_PATH . 'uploads/');
define('UPLOAD_URL', SITE_URL . '/uploads/');
define('AVATAR_PATH', UPLOAD_PATH . 'avatars/');
define('AVATAR_URL', SITE_URL . '/uploads/avatars/');
define('EVENT_IMAGE_PATH', UPLOAD_PATH . 'events/');
define('EVENT_IMAGE_URL', SITE_URL . '/uploads/events/');
define('GALLERY_PATH', UPLOAD_PATH . 'gallery/');
define('GALLERY_URL', SITE_URL . '/uploads/gallery/');

// Sessions
session_start();
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Fonctions de base de données Supabase
function supabase_request($endpoint, $method = 'GET', $data = null, $use_service_key = false) {
    $url = SUPABASE_URL . '/rest/v1/' . $endpoint;
    $key = $use_service_key ? SUPABASE_SERVICE_KEY : SUPABASE_ANON_KEY;
    
    $headers = [
        'apikey: ' . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . $key,
        'Content-Type: application/json'
    ];
    
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    
    if ($data && in_array($method, ['POST', 'PATCH', 'PUT'])) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    }
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($httpCode >= 200 && $httpCode < 300) {
        return json_decode($response, true);
    }
    
    error_log("Supabase Error ($httpCode): $response");
    return null;
}

// Fonctions utilitaires
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function isAdmin() {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin';
}

function isActiveMember() {
    return isset($_SESSION['user_role']) && in_array($_SESSION['user_role'], ['admin', 'active']);
}

function redirect($url) {
    header("Location: " . $url);
    exit();
}

function sanitize($data) {
    if (is_array($data)) {
        return array_map('sanitize', $data);
    }
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

function generateCSRFToken() {
    return $_SESSION['csrf_token'];
}

function verifyCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// Upload de fichier
function uploadFile($file, $targetDir, $options = []) {
    if (!file_exists($targetDir)) {
        mkdir($targetDir, 0777, true);
    }
    
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['error' => 'Erreur lors du téléchargement'];
    }
    
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $fileName = uniqid() . '_' . date('Ymd_His') . '.' . $extension;
    $targetPath = $targetDir . $fileName;
    
    if (move_uploaded_file($file['tmp_name'], $targetPath)) {
        return ['success' => true, 'filename' => $fileName];
    }
    
    return ['error' => 'Impossible de déplacer le fichier'];
}