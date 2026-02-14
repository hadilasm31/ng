<?php
// api/gallery.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

require_once '../includes/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        handleGet();
        break;
        
    case 'POST':
        handlePost();
        break;
        
    case 'DELETE':
        handleDelete();
        break;
        
    default:
        http_response_code(405);
        echo json_encode(['error' => 'Méthode non autorisée']);
}

function handleGet() {
    if (isset($_GET['category'])) {
        // Filtrer par catégorie
        $category = supabase_escape($_GET['category']);
        $result = supabase_request("gallery?category=eq.{$category}&order=uploaded_at.desc&select=*");
        echo json_encode($result ?: []);
        
    } elseif (isset($_GET['event'])) {
        // Photos d'un événement spécifique
        $event_id = intval($_GET['event']);
        $result = supabase_request("gallery?event_id=eq.{$event_id}&order=uploaded_at.desc&select=*");
        echo json_encode($result ?: []);
        
    } elseif (isset($_GET['activity'])) {
        // Photos d'une activité spécifique
        $activity_id = intval($_GET['activity']);
        $result = supabase_request("gallery?activity_id=eq.{$activity_id}&order=uploaded_at.desc&select=*");
        echo json_encode($result ?: []);
        
    } elseif (isset($_GET['recent'])) {
        // Photos récentes
        $limit = intval($_GET['recent'] ?? 12);
        $result = supabase_request("gallery?order=uploaded_at.desc&limit={$limit}&select=id,title,image,thumbnail,category,description");
        echo json_encode($result ?: []);
        
    } else {
        // Toutes les photos
        $result = supabase_request("gallery?order=uploaded_at.desc&select=*");
        echo json_encode($result ?: []);
    }
}

function handlePost() {
    // Ajouter des photos (admin seulement)
    if (!isAdmin()) {
        echo json_encode(['error' => 'Non autorisé']);
        return;
    }
    
    // Vérifier si des fichiers ont été uploadés
    if (empty($_FILES['photos'])) {
        echo json_encode(['error' => 'Aucune photo sélectionnée']);
        return;
    }
    
    $category = $_POST['category'] ?? 'general';
    $event_id = isset($_POST['event_id']) ? intval($_POST['event_id']) : null;
    $activity_id = isset($_POST['activity_id']) ? intval($_POST['activity_id']) : null;
    $description = $_POST['description'] ?? '';
    
    $uploaded = [];
    $errors = [];
    
    // Traiter chaque fichier
    $files = $_FILES['photos'];
    $fileCount = is_array($files['name']) ? count($files['name']) : 1;
    
    for ($i = 0; $i < $fileCount; $i++) {
        $file = [
            'name' => is_array($files['name']) ? $files['name'][$i] : $files['name'],
            'type' => is_array($files['type']) ? $files['type'][$i] : $files['type'],
            'tmp_name' => is_array($files['tmp_name']) ? $files['tmp_name'][$i] : $files['tmp_name'],
            'error' => is_array($files['error']) ? $files['error'][$i] : $files['error'],
            'size' => is_array($files['size']) ? $files['size'][$i] : $files['size']
        ];
        
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = "Erreur pour {$file['name']}";
            continue;
        }
        
        // Upload du fichier
        $upload = uploadFile($file, GALLERY_PATH, [
            'allowed_types' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
            'max_size' => 10 * 1024 * 1024, // 10MB
            'create_thumb' => true,
            'thumb_size' => 300
        ]);
        
        if (!$upload['success']) {
            $errors[] = "Erreur pour {$file['name']}: {$upload['error']}";
            continue;
        }
        
        // Sauvegarder en base de données
        $data = [
            'title' => $description ?: $file['name'],
            'image' => $upload['filename'],
            'thumbnail' => 'thumb_' . $upload['filename'],
            'category' => $category,
            'description' => $description,
            'event_id' => $event_id,
            'activity_id' => $activity_id,
            'uploaded_by' => $_SESSION['user_id'],
            'uploaded_at' => date('Y-m-d H:i:s')
        ];
        
        $result = supabase_request('gallery', 'POST', $data, true);
        
        if ($result) {
            $uploaded[] = $upload['filename'];
        } else {
            $errors[] = "Erreur base de données pour {$file['name']}";
        }
    }
    
    echo json_encode([
        'success' => count($uploaded) > 0,
        'uploaded' => count($uploaded),
        'errors' => $errors
    ]);
}

function handleDelete() {
    // Supprimer une photo (admin seulement)
    if (!isAdmin()) {
        echo json_encode(['error' => 'Non autorisé']);
        return;
    }
    
    if (!isset($_GET['id'])) {
        echo json_encode(['error' => 'ID requis']);
        return;
    }
    
    $id = intval($_GET['id']);
    
    // Récupérer les infos de la photo pour supprimer le fichier
    $photo = supabase_request("gallery?id=eq.{$id}&select=image,thumbnail");
    
    if (!empty($photo)) {
        $photo = $photo[0];
        
        // Supprimer les fichiers
        $imagePath = GALLERY_PATH . $photo['image'];
        $thumbPath = GALLERY_PATH . $photo['thumbnail'];
        
        if (file_exists($imagePath)) unlink($imagePath);
        if (file_exists($thumbPath)) unlink($thumbPath);
    }
    
    // Supprimer de la base
    $result = supabase_request("gallery?id=eq.{$id}", 'DELETE', null, true);
    
    if ($result !== null) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['error' => 'Erreur lors de la suppression']);
    }
}

function supabase_escape($string) {
    return str_replace("'", "''", $string);
}
?>