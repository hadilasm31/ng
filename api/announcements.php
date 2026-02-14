<?php
// api/announcements.php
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
        // Annonce spécifique
        $id = intval($_GET['id']);
        $result = supabase_request("announcements?id=eq.{$id}&select=*,created_by:members!created_by(nom,prenom,avatar)");
        echo json_encode($result[0] ?? null);
        
    } elseif (isset($_GET['important'])) {
        // Annonces importantes
        $result = supabase_request(
            "announcements?importance=in.(important,urgent)&publish_date=lte." . date('Y-m-d H:i:s') . "&order=created_at.desc&select=*"
        );
        
        // Filtrer selon la visibilité
        $result = array_filter($result ?: [], function($announcement) {
            return checkVisibility($announcement['visibility']);
        });
        
        echo json_encode(array_values($result));
        
    } else {
        // Annonces récentes
        $limit = isset($_GET['limit']) ? intval($_GET['limit']) : 10;
        
        $result = supabase_request(
            "announcements?publish_date=lte." . date('Y-m-d H:i:s') . "&order=created_at.desc&limit={$limit}&select=*,created_by:members!created_by(nom,prenom,avatar)"
        );
        
        // Filtrer selon la visibilité
        $result = array_filter($result ?: [], function($announcement) {
            return checkVisibility($announcement['visibility']);
        });
        
        echo json_encode(array_values($result));
    }
}

function handlePost() {
    // Créer une annonce (admin seulement)
    if (!isAdmin()) {
        echo json_encode(['error' => 'Non autorisé']);
        return;
    }
    
    $data = json_decode(file_get_contents('php://input'), true);
    
    $required = ['title', 'content'];
    foreach ($required as $field) {
        if (empty($data[$field])) {
            echo json_encode(['error' => "Le champ $field est requis"]);
            return;
        }
    }
    
    $data['created_by'] = $_SESSION['user_id'];
    $data['created_at'] = date('Y-m-d H:i:s');
    $data['publish_date'] = $data['publish_date'] ?? date('Y-m-d H:i:s');
    
    $result = supabase_request('announcements', 'POST', $data, true);
    
    if ($result) {
        // Notifier les membres concernés
        $visibility = $data['visibility'] ?? 'all';
        
        $query = "members?status=eq.active&select=id";
        if ($visibility === 'active') {
            $query .= "&role=in.(admin,active)";
        } elseif ($visibility === 'members') {
            $query .= "&role=in.(admin,active,member)";
        }
        
        $members = supabase_request($query);
        
        foreach ($members ?: [] as $member) {
            supabase_request('notifications', 'POST', [
                'user_id' => $member['id'],
                'type' => 'announcement',
                'title' => $data['title'],
                'content' => substr($data['content'], 0, 100) . '...',
                'link' => '/dashboard/membre.html?tab=announcements'
            ], true);
        }
        
        echo json_encode(['success' => true, 'id' => $result[0]['id']]);
    } else {
        echo json_encode(['error' => 'Erreur lors de la création']);
    }
}

function handlePut() {
    // Modifier une annonce (admin seulement)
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
    
    $result = supabase_request("announcements?id=eq.{$id}", 'PATCH', $data, true);
    
    if ($result !== null) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['error' => 'Erreur lors de la modification']);
    }
}

function handleDelete() {
    // Supprimer une annonce (admin seulement)
    if (!isAdmin()) {
        echo json_encode(['error' => 'Non autorisé']);
        return;
    }
    
    if (!isset($_GET['id'])) {
        echo json_encode(['error' => 'ID requis']);
        return;
    }
    
    $id = intval($_GET['id']);
    
    $result = supabase_request("announcements?id=eq.{$id}", 'DELETE', null, true);
    
    if ($result !== null) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['error' => 'Erreur lors de la suppression']);
    }
}

function checkVisibility($visibility) {
    if ($visibility === 'public') return true;
    if (!isLoggedIn()) return false;
    if ($visibility === 'members') return true;
    if ($visibility === 'active') return isActiveMember();
    if ($visibility === 'admin') return isAdmin();
    return false;
}
?>