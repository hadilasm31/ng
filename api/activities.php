<?php
// api/activities.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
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
        
    case 'PUT':
        handlePut();
        break;
        
    case 'DELETE':
        handleDelete();
        break;
        
    default:
        http_response_code(405);
        echo json_encode(['error' => 'Méthode non autorisée']);
}

function handleGet() {
    if (isset($_GET['id'])) {
        // Activité spécifique
        $id = intval($_GET['id']);
        $result = supabase_request("activities?id=eq.{$id}&select=*");
        
        if (empty($result)) {
            echo json_encode(['error' => 'Activité non trouvée']);
            return;
        }
        
        echo json_encode($result[0]);
        
    } elseif (isset($_GET['category'])) {
        // Filtrer par catégorie
        $category = supabase_escape($_GET['category']);
        $result = supabase_request("activities?category=eq.{$category}&order=date.desc&select=*");
        echo json_encode($result ?: []);
        
    } elseif (isset($_GET['recent'])) {
        // Activités récentes pour la page d'accueil
        $limit = intval($_GET['recent'] ?? 3);
        $result = supabase_request("activities?order=date.desc&limit={$limit}&select=id,title,description,category,date,image,report");
        echo json_encode($result ?: []);
        
    } else {
        // Toutes les activités
        $result = supabase_request("activities?order=date.desc&select=*");
        echo json_encode($result ?: []);
    }
}

function handlePost() {
    // Créer une activité (admin seulement)
    if (!isAdmin()) {
        echo json_encode(['error' => 'Non autorisé']);
        return;
    }
    
    $data = json_decode(file_get_contents('php://input'), true);
    
    $required = ['title', 'description', 'category', 'date'];
    foreach ($required as $field) {
        if (empty($data[$field])) {
            echo json_encode(['error' => "Le champ $field est requis"]);
            return;
        }
    }
    
    $data['created_at'] = date('Y-m-d H:i:s');
    
    $result = supabase_request('activities', 'POST', $data, true);
    
    if ($result) {
        echo json_encode(['success' => true, 'id' => $result[0]['id']]);
    } else {
        echo json_encode(['error' => 'Erreur lors de la création']);
    }
}

function handlePut() {
    // Modifier une activité (admin seulement)
    if (!isAdmin()) {
        echo json_encode(['error' => 'Non autorisé']);
        return;
    }
    
    if (!isset($_GET['id'])) {
        echo json_encode(['error' => 'ID requis']);
        return;
    }
    
    $id = intval($_GET['id']);
    $data = json_decode(file_get_contents('php://input'), true);
    
    $data['updated_at'] = date('Y-m-d H:i:s');
    
    $result = supabase_request("activities?id=eq.{$id}", 'PATCH', $data, true);
    
    if ($result !== null) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['error' => 'Erreur lors de la modification']);
    }
}

function handleDelete() {
    // Supprimer une activité (admin seulement)
    if (!isAdmin()) {
        echo json_encode(['error' => 'Non autorisé']);
        return;
    }
    
    if (!isset($_GET['id'])) {
        echo json_encode(['error' => 'ID requis']);
        return;
    }
    
    $id = intval($_GET['id']);
    
    $result = supabase_request("activities?id=eq.{$id}", 'DELETE', null, true);
    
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