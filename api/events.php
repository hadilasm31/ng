<?php
// api/events.php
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
        // Événement spécifique
        $id = intval($_GET['id']);
        $result = supabase_request("events?id=eq.{$id}&select=*");
        
        if (empty($result)) {
            echo json_encode(['error' => 'Événement non trouvé']);
            return;
        }
        
        $event = $result[0];
        
        // Récupérer les participants
        $participants = supabase_request(
            "event_registrations?event_id=eq.{$id}&select=user_id,guests,message,registered_at,status,user:members(id,nom,prenom,email,avatar)"
        );
        
        $event['participants'] = $participants ?: [];
        $event['participants_count'] = count($participants ?: []);
        
        echo json_encode($event);
        
    } elseif (isset($_GET['upcoming'])) {
        // Événements à venir
        $result = supabase_request(
            "events?date=gte." . date('Y-m-d') . "&order=date.asc&select=id,title,description,date,location,image,category,max_participants,current_participants,visibility"
        );
        
        // Filtrer selon la visibilité si non connecté
        if (!isLoggedIn()) {
            $result = array_filter($result ?: [], function($event) {
                return $event['visibility'] === 'public';
            });
        } elseif (!isActiveMember()) {
            $result = array_filter($result ?: [], function($event) {
                return in_array($event['visibility'], ['public', 'members']);
            });
        }
        
        echo json_encode(array_values($result ?: []));
        
    } elseif (isset($_GET['past'])) {
        // Événements passés
        $result = supabase_request(
            "events?date=lt." . date('Y-m-d') . "&order=date.desc&select=id,title,description,date,location,image,category"
        );
        echo json_encode($result ?: []);
        
    } elseif (isset($_GET['calendar'])) {
        // Événements pour le calendrier
        $year = $_GET['year'] ?? date('Y');
        $month = $_GET['month'] ?? date('m');
        
        $start = "$year-$month-01";
        $end = date('Y-m-t', strtotime($start));
        
        $result = supabase_request(
            "events?date=gte.$start&date=lte.$end&select=id,title,date,location,category"
        );
        
        $events = [];
        foreach ($result ?: [] as $event) {
            $day = date('j', strtotime($event['date']));
            if (!isset($events[$day])) {
                $events[$day] = [];
            }
            $events[$day][] = $event;
        }
        
        echo json_encode($events);
        
    } elseif (isset($_GET['stats'])) {
        // Statistiques (admin seulement)
        if (!isAdmin()) {
            echo json_encode(['error' => 'Non autorisé']);
            return;
        }
        
        $stats = [
            'total' => count(supabase_request("events?select=id") ?: []),
            'upcoming' => count(supabase_request("events?date=gte." . date('Y-m-d') . "&select=id") ?: []),
            'past' => count(supabase_request("events?date=lt." . date('Y-m-d') . "&select=id") ?: [])
        ];
        
        echo json_encode($stats);
        
    } else {
        // Tous les événements (admin seulement)
        if (!isAdmin()) {
            echo json_encode(['error' => 'Non autorisé']);
            return;
        }
        
        $result = supabase_request("events?order=date.desc&select=*");
        echo json_encode($result ?: []);
    }
}

function handlePost() {
    // Créer un événement (admin seulement)
    if (!isAdmin()) {
        echo json_encode(['error' => 'Non autorisé']);
        return;
    }
    
    $data = json_decode(file_get_contents('php://input'), true);
    
    // Validation
    $required = ['title', 'description', 'date', 'location'];
    foreach ($required as $field) {
        if (empty($data[$field])) {
            echo json_encode(['error' => "Le champ $field est requis"]);
            return;
        }
    }
    
    $data['created_by'] = $_SESSION['user_id'];
    $data['created_at'] = date('Y-m-d H:i:s');
    $data['current_participants'] = 0;
    
    $result = supabase_request('events', 'POST', $data, true);
    
    if ($result) {
        // Notifier les membres
        supabase_request('notifications', 'POST', [
            'type' => 'new_event',
            'title' => 'Nouvel événement',
            'content' => $data['title'] . ' - ' . date('d/m/Y', strtotime($data['date'])),
            'link' => '/evenements.html?id=' . $result[0]['id']
        ], true);
        
        echo json_encode(['success' => true, 'id' => $result[0]['id']]);
    } else {
        echo json_encode(['error' => 'Erreur lors de la création']);
    }
}

function handlePut() {
    // Modifier un événement (admin seulement)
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
    
    $result = supabase_request("events?id=eq.{$id}", 'PATCH', $data, true);
    
    if ($result !== null) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['error' => 'Erreur lors de la modification']);
    }
}

function handleDelete() {
    // Supprimer un événement (admin seulement)
    if (!isAdmin()) {
        echo json_encode(['error' => 'Non autorisé']);
        return;
    }
    
    if (!isset($_GET['id'])) {
        echo json_encode(['error' => 'ID requis']);
        return;
    }
    
    $id = intval($_GET['id']);
    
    $result = supabase_request("events?id=eq.{$id}", 'DELETE', null, true);
    
    if ($result !== null) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['error' => 'Erreur lors de la suppression']);
    }
}
?>