<?php
// api/upload.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

require_once '../includes/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Méthode non autorisée']);
    exit();
}

if (!isLoggedIn()) {
    echo json_encode(['error' => 'Non autorisé']);
    exit();
}

$type = $_GET['type'] ?? 'general';

switch ($type) {
    case 'avatar':
        handleAvatarUpload();
        break;
        
    case 'event':
        handleEventImageUpload();
        break;
        
    case 'activity':
        handleActivityImageUpload();
        break;
        
    case 'gallery':
        handleGalleryUpload();
        break;
        
    default:
        echo json_encode(['error' => 'Type d\'upload invalide']);
}

function handleAvatarUpload() {
    if (empty($_FILES['file'])) {
        echo json_encode(['error' => 'Aucun fichier']);
        return;
    }
    
    $file = $_FILES['file'];
    
    $upload = uploadFile($file, AVATAR_PATH, [
        'allowed_types' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
        'max_size' => 2 * 1024 * 1024, // 2MB
        'create_thumb' => true,
        'thumb_size' => 150
    ]);
    
    if (!$upload['success']) {
        echo json_encode(['error' => $upload['error']]);
        return;
    }
    
    // Mettre à jour l'avatar de l'utilisateur
    supabase_request("members?id=eq.{$_SESSION['user_id']}", 'PATCH', [
        'avatar' => $upload['filename']
    ], true);
    
    $_SESSION['user_avatar'] = $upload['filename'];
    
    echo json_encode([
        'success' => true,
        'filename' => $upload['filename'],
        'url' => AVATAR_URL . $upload['filename']
    ]);
}

function handleEventImageUpload() {
    if (!isAdmin()) {
        echo json_encode(['error' => 'Non autorisé']);
        return;
    }
    
    if (empty($_FILES['file'])) {
        echo json_encode(['error' => 'Aucun fichier']);
        return;
    }
    
    $file = $_FILES['file'];
    
    $upload = uploadFile($file, EVENT_IMAGE_PATH, [
        'allowed_types' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
        'max_size' => 5 * 1024 * 1024, // 5MB
        'create_thumb' => true,
        'thumb_size' => 300
    ]);
    
    if (!$upload['success']) {
        echo json_encode(['error' => $upload['error']]);
        return;
    }
    
    echo json_encode([
        'success' => true,
        'filename' => $upload['filename'],
        'url' => EVENT_IMAGE_URL . $upload['filename']
    ]);
}

function handleActivityImageUpload() {
    if (!isAdmin()) {
        echo json_encode(['error' => 'Non autorisé']);
        return;
    }
    
    if (empty($_FILES['file'])) {
        echo json_encode(['error' => 'Aucun fichier']);
        return;
    }
    
    $file = $_FILES['file'];
    
    $upload = uploadFile($file, UPLOAD_PATH . 'activities/', [
        'allowed_types' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
        'max_size' => 5 * 1024 * 1024, // 5MB
        'create_thumb' => true,
        'thumb_size' => 300
    ]);
    
    if (!$upload['success']) {
        echo json_encode(['error' => $upload['error']]);
        return;
    }
    
    echo json_encode([
        'success' => true,
        'filename' => $upload['filename'],
        'url' => SITE_URL . '/uploads/activities/' . $upload['filename']
    ]);
}

function handleGalleryUpload() {
    if (!isAdmin()) {
        echo json_encode(['error' => 'Non autorisé']);
        return;
    }
    
    if (empty($_FILES['file'])) {
        echo json_encode(['error' => 'Aucun fichier']);
        return;
    }
    
    $file = $_FILES['file'];
    
    $upload = uploadFile($file, GALLERY_PATH, [
        'allowed_types' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
        'max_size' => 10 * 1024 * 1024, // 10MB
        'create_thumb' => true,
        'thumb_size' => 300
    ]);
    
    if (!$upload['success']) {
        echo json_encode(['error' => $upload['error']]);
        return;
    }
    
    echo json_encode([
        'success' => true,
        'filename' => $upload['filename'],
        'url' => GALLERY_URL . $upload['filename'],
        'thumb_url' => GALLERY_URL . 'thumb_' . $upload['filename']
    ]);
}
?>