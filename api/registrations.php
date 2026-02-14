<?php
// api/registrations.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

require_once '../includes/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

if (!isLoggedIn()) {
    echo json_encode(['error' => 'Veuillez vous connecter']);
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
    $user_id = $_SESSION['user_id'];
    
    if (isset($_GET['event_id'])) {
        // Vérifier si l'utilisateur est inscrit à un événement spécifique
        $event_id = intval($_GET['event_id']);
        $result = supabase_request("event_registrations?event_id=eq.{$event_id}&user_id=eq.{$user_id}&select=*");
        
        echo json_encode(['registered' => !empty($result)]);
        
    } elseif (isset($_GET['my_events'])) {
        // Récupérer les événements de l'utilisateur
        $result = supabase_request(
            "event_registrations?user_id=eq.{$user_id}&select=event_id,status,registered_at,guests,message,event:events(*)"
        );
        
        $events = [];
        foreach ($result ?: [] as $reg) {
            if ($reg['event']) {
                $reg['event']['registration'] = [
                    'status' => $reg['status'],
                    'registered_at' => $reg['registered_at'],
                    'guests' => $reg['guests']
                ];
                $events[] = $reg['event'];
            }
        }
        
        echo json_encode($events);
        
    } elseif (isset($_GET['event']) && isAdmin()) {
        // Récupérer tous les inscrits à un événement (admin)
        $event_id = intval($_GET['event']);
        $result = supabase_request(
            "event_registrations?event_id=eq.{$event_id}&select=*,user:members(id,nom,prenom,email,telephone)"
        );
        
        echo json_encode($result ?: []);
    }
}

function handlePost() {
    $data = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($data['event_id'])) {
        echo json_encode(['error' => 'ID de l\'événement requis']);
        return;
    }
    
    $event_id = intval($data['event_id']);
    $user_id = $_SESSION['user_id'];
    
    // Vérifier si l'événement existe et n'est pas passé
    $event = supabase_request("events?id=eq.{$event_id}&select=id,date,max_participants,current_participants,title");
    
    if (empty($event)) {
        echo json_encode(['error' => 'Événement non trouvé']);
        return;
    }
    
    $event = $event[0];
    
    // Vérifier si l'événement n'est pas déjà passé
    if (strtotime($event['date']) < time()) {
        echo json_encode(['error' => 'Impossible de s\'inscrire à un événement passé']);
        return;
    }
    
    // Vérifier si déjà inscrit
    $existing = supabase_request("event_registrations?event_id=eq.{$event_id}&user_id=eq.{$user_id}&select=id");
    if (!empty($existing)) {
        echo json_encode(['error' => 'Vous êtes déjà inscrit à cet événement']);
        return;
    }
    
    // Vérifier la capacité
    if ($event['max_participants'] && $event['current_participants'] >= $event['max_participants']) {
        echo json_encode(['error' => 'Cet événement est complet']);
        return;
    }
    
    // Créer l'inscription
    $registration = [
        'event_id' => $event_id,
        'user_id' => $user_id,
        'guests' => intval($data['guests'] ?? 0),
        'message' => $data['message'] ?? null,
        'status' => 'confirmed',
        'registered_at' => date('Y-m-d H:i:s')
    ];
    
    $result = supabase_request('event_registrations', 'POST', $registration, true);
    
    if ($result) {
        // Le trigger SQL va automatiquement mettre à jour current_participants
        
        // Créer une notification
        supabase_request('notifications', 'POST', [
            'user_id' => $user_id,
            'type' => 'event_registration',
            'title' => 'Inscription confirmée',
            'content' => 'Vous êtes inscrit à : ' . $event['title'],
            'link' => '/evenements.html?id=' . $event_id
        ], true);
        
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['error' => 'Erreur lors de l\'inscription']);
    }
}

function handleDelete() {
    if (!isset($_GET['id'])) {
        echo json_encode(['error' => 'ID de l\'événement requis']);
        return;
    }
    
    $event_id = intval($_GET['id']);
    $user_id = $_SESSION['user_id'];
    
    // Vérifier si l'inscription existe
    $registration = supabase_request("event_registrations?event_id=eq.{$event_id}&user_id=eq.{$user_id}&select=id");
    
    if (empty($registration)) {
        echo json_encode(['error' => 'Inscription non trouvée']);
        return;
    }
    
    $result = supabase_request("event_registrations?event_id=eq.{$event_id}&user_id=eq.{$user_id}", 'DELETE', null, true);
    
    if ($result !== null) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['error' => 'Erreur lors de l\'annulation']);
    }
}
?>