<?php
// api/content.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, OPTIONS');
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
    case 'PUT':
        handleUpdate();
        break;
        
    default:
        http_response_code(405);
        echo json_encode(['error' => 'Méthode non autorisée']);
}

function handleGet() {
    if (isset($_GET['page'])) {
        // Récupérer tout le contenu d'une page
        $page = supabase_escape($_GET['page']);
        $result = supabase_request("content?page=eq.{$page}&order=order_index.asc&select=*");
        
        $content = [];
        foreach ($result ?: [] as $item) {
            $content[$item['section']] = [
                'title' => $item['title'],
                'content' => $item['content'],
                'image' => $item['image']
            ];
        }
        
        echo json_encode($content);
        
    } elseif (isset($_GET['section'])) {
        // Récupérer une section spécifique
        $page = supabase_escape($_GET['page'] ?? 'home');
        $section = supabase_escape($_GET['section']);
        
        $result = supabase_request("content?page=eq.{$page}&section=eq.{$section}&select=*");
        
        if (!empty($result)) {
            echo json_encode($result[0]);
        } else {
            echo json_encode(null);
        }
        
    } elseif (isset($_GET['home'])) {
        // Contenu de la page d'accueil
        $result = supabase_request("content?page=eq.home&order=order_index.asc&select=*");
        
        $content = [];
        foreach ($result ?: [] as $item) {
            $content[$item['section']] = [
                'title' => $item['title'],
                'content' => $item['content'],
                'image' => $item['image']
            ];
        }
        
        echo json_encode($content);
        
    } elseif (isset($_GET['about'])) {
        // Contenu de la page À propos
        $result = supabase_request("content?page=eq.about&order=order_index.asc&select=*");
        
        $content = [];
        foreach ($result ?: [] as $item) {
            $content[$item['section']] = [
                'title' => $item['title'],
                'content' => $item['content'],
                'image' => $item['image']
            ];
        }
        
        echo json_encode($content);
        
    } elseif (isset($_GET['stats'])) {
        // Récupérer les statistiques
        $result = supabase_request("statistics?select=*");
        
        $stats = [];
        foreach ($result ?: [] as $stat) {
            $stats[$stat['stat_key']] = [
                'value' => $stat['stat_value'],
                'label' => $stat['stat_label'],
                'icon' => $stat['icon']
            ];
        }
        
        echo json_encode($stats);
    }
}

function handleUpdate() {
    // Mettre à jour le contenu (admin seulement)
    if (!isAdmin()) {
        echo json_encode(['error' => 'Non autorisé']);
        return;
    }
    
    $data = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($data['page']) || !isset($data['section']) || !isset($data['content'])) {
        echo json_encode(['error' => 'Données incomplètes']);
        return;
    }
    
    // Vérifier si la section existe déjà
    $existing = supabase_request(
        "content?page=eq.{$data['page']}&section=eq.{$data['section']}&select=id"
    );
    
    $updateData = [
        'title' => $data['title'] ?? null,
        'content' => $data['content'],
        'image' => $data['image'] ?? null,
        'order_index' => $data['order_index'] ?? 0,
        'updated_at' => date('Y-m-d H:i:s'),
        'updated_by' => $_SESSION['user_id']
    ];
    
    if (!empty($existing)) {
        // Mettre à jour existant
        $id = $existing[0]['id'];
        $result = supabase_request("content?id=eq.{$id}", 'PATCH', $updateData, true);
    } else {
        // Créer nouveau
        $updateData['page'] = $data['page'];
        $updateData['section'] = $data['section'];
        $result = supabase_request('content', 'POST', $updateData, true);
    }
    
    if ($result !== null) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['error' => 'Erreur lors de la mise à jour']);
    }
}

function supabase_escape($string) {
    return str_replace("'", "''", $string);
}
?>