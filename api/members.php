<?php
// api/members.php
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
    global $supabase;
    
    // Vérifier les permissions
    if (isset($_GET['id'])) {
        // Récupérer un membre spécifique
        if (!isLoggedIn() && !isset($_GET['public'])) {
            echo json_encode(['error' => 'Non autorisé']);
            return;
        }
        
        $id = intval($_GET['id']);
        $result = supabase_request("members?id=eq.{$id}&select=id,nom,prenom,email,telephone,ville,avatar,role,status,created_at,lycee_technique,nom_lycee,filiere,annee_depart");
        
        if (empty($result)) {
            echo json_encode(['error' => 'Membre non trouvé']);
            return;
        }
        
        echo json_encode($result[0]);
        
    } elseif (isset($_GET['pending'])) {
        // Membres en attente (admin seulement)
        if (!isAdmin()) {
            echo json_encode(['error' => 'Non autorisé']);
            return;
        }
        
        $result = supabase_request("members?status=eq.pending&order=created_at.desc&select=id,nom,prenom,email,telephone,ville,motivation,created_at,lycee_technique,nom_lycee,filiere,annee_depart");
        echo json_encode($result ?: []);
        
    } elseif (isset($_GET['active'])) {
        // Membres actifs (admin seulement)
        if (!isAdmin()) {
            echo json_encode(['error' => 'Non autorisé']);
            return;
        }
        
        $result = supabase_request("members?status=eq.active&order=created_at.desc&select=id,nom,prenom,email,telephone,ville,avatar,role,created_at,last_login");
        echo json_encode($result ?: []);
        
    } elseif (isset($_GET['stats'])) {
        // Statistiques (admin seulement)
        if (!isAdmin()) {
            echo json_encode(['error' => 'Non autorisé']);
            return;
        }
        
        $stats = [
            'total' => count(supabase_request("members?select=id") ?: []),
            'pending' => count(supabase_request("members?status=eq.pending&select=id") ?: []),
            'active' => count(supabase_request("members?status=eq.active&select=id") ?: []),
            'admin' => count(supabase_request("members?role=eq.admin&select=id") ?: []),
            'newsletter' => count(supabase_request("members?newsletter=eq.true&select=id") ?: [])
        ];
        
        echo json_encode($stats);
        
    } else {
        // Liste des membres (admin seulement)
        if (!isAdmin()) {
            echo json_encode(['error' => 'Non autorisé']);
            return;
        }
        
        $result = supabase_request("members?order=created_at.desc&select=id,nom,prenom,email,telephone,ville,avatar,role,status,created_at,last_login");
        echo json_encode($result ?: []);
    }
}

function handlePost() {
    // Inscription d'un nouveau membre
    $data = json_decode(file_get_contents('php://input'), true);
    
    // Validation
    $errors = validateMemberData($data);
    if (!empty($errors)) {
        echo json_encode(['error' => $errors]);
        return;
    }
    
    // Vérifier si l'email existe déjà
    $existing = supabase_request("members?email=eq.{$data['email']}&select=id");
    if (!empty($existing)) {
        echo json_encode(['error' => 'Cet email est déjà utilisé']);
        return;
    }
    
    // Hasher le mot de passe
    $data['password'] = password_hash($data['password'], PASSWORD_DEFAULT);
    $data['status'] = 'pending';
    $data['role'] = 'member';
    $data['created_at'] = date('Y-m-d H:i:s');
    
    // Gérer l'upload de l'avatar si présent
    if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
        $upload = uploadFile($_FILES['avatar'], AVATAR_PATH, ['max_size' => 2 * 1024 * 1024]);
        if ($upload['success']) {
            $data['avatar'] = $upload['filename'];
        }
    }
    
    // Insérer dans Supabase
    $result = supabase_request('members', 'POST', $data, true);
    
    if ($result) {
        // Créer une notification pour les admins
        supabase_request('notifications', 'POST', [
            'user_id' => null, // Notification globale
            'type' => 'new_member',
            'title' => 'Nouvelle demande d\'adhésion',
            'content' => $data['prenom'] . ' ' . $data['nom'] . ' a fait une demande d\'adhésion',
            'link' => '/dashboard/admin.html?tab=members'
        ], true);
        
        echo json_encode(['success' => true, 'message' => 'Inscription réussie. En attente de validation.']);
    } else {
        echo json_encode(['error' => 'Erreur lors de l\'inscription']);
    }
}

function handlePut() {
    // Mise à jour d'un membre
    if (!isLoggedIn()) {
        echo json_encode(['error' => 'Non autorisé']);
        return;
    }
    
    $id = isset($_GET['id']) ? intval($_GET['id']) : $_SESSION['user_id'];
    
    // Vérifier les permissions
    if ($id != $_SESSION['user_id'] && !isAdmin()) {
        echo json_encode(['error' => 'Non autorisé']);
        return;
    }
    
    $data = json_decode(file_get_contents('php://input'), true);
    
    // Ne pas permettre la modification de certains champs
    unset($data['id'], $data['password'], $data['role'], $data['status'], $data['created_at']);
    
    $data['updated_at'] = date('Y-m-d H:i:s');
    
    $result = supabase_request("members?id=eq.{$id}", 'PATCH', $data, true);
    
    if ($result !== null) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['error' => 'Erreur lors de la mise à jour']);
    }
}

function handleDelete() {
    // Supprimer un membre (admin seulement)
    if (!isAdmin()) {
        echo json_encode(['error' => 'Non autorisé']);
        return;
    }
    
    if (!isset($_GET['id'])) {
        echo json_encode(['error' => 'ID requis']);
        return;
    }
    
    $id = intval($_GET['id']);
    
    // Ne pas supprimer son propre compte
    if ($id == $_SESSION['user_id']) {
        echo json_encode(['error' => 'Vous ne pouvez pas supprimer votre propre compte']);
        return;
    }
    
    $result = supabase_request("members?id=eq.{$id}", 'DELETE', null, true);
    
    if ($result !== null) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['error' => 'Erreur lors de la suppression']);
    }
}

function validateMemberData($data) {
    $errors = [];
    
    $required = ['nom', 'prenom', 'email', 'telephone', 'ville', 'password', 'motivation'];
    foreach ($required as $field) {
        if (empty($data[$field])) {
            $errors[$field] = 'Champ requis';
        }
    }
    
    if (!empty($data['email']) && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Email invalide';
    }
    
    if (!empty($data['telephone']) && !preg_match('/^[0-9+\-\s]{10,}$/', $data['telephone'])) {
        $errors['telephone'] = 'Téléphone invalide';
    }
    
    if (!empty($data['password']) && strlen($data['password']) < 6) {
        $errors['password'] = 'Le mot de passe doit faire au moins 6 caractères';
    }
    
    if (isset($data['lycee_technique']) && $data['lycee_technique'] === 'oui') {
        if (empty($data['nom_lycee'])) $errors['nom_lycee'] = 'Nom du lycée requis';
        if (empty($data['filiere'])) $errors['filiere'] = 'Filière requise';
        if (empty($data['annee_depart'])) $errors['annee_depart'] = 'Année de départ requise';
    }
    
    return $errors;
}
?>