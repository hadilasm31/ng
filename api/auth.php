<?php
// api/auth.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

require_once '../includes/config.php';

// Gérer les requêtes OPTIONS (CORS preflight)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Uniquement les requêtes POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Méthode non autorisée']);
    exit();
}

$input = json_decode(file_get_contents('php://input'), true);

if (!isset($input['action'])) {
    echo json_encode(['error' => 'Action requise']);
    exit();
}

switch ($input['action']) {
    case 'login':
        handleLogin($input);
        break;
        
    case 'logout':
        handleLogout();
        break;
        
    case 'check':
        handleCheck();
        break;
        
    case 'reset_password':
        handleResetPassword($input);
        break;
        
    case 'change_password':
        handleChangePassword($input);
        break;
        
    default:
        echo json_encode(['error' => 'Action invalide']);
}

function handleLogin($data) {
    if (!isset($data['email']) || !isset($data['password'])) {
        echo json_encode(['error' => 'Email et mot de passe requis']);
        return;
    }
    
    // Récupérer l'utilisateur depuis Supabase
    $email = supabase_escape($data['email']);
    $result = supabase_request("members?email=eq.{$email}&select=*");
    
    if (empty($result) || !is_array($result) || count($result) === 0) {
        echo json_encode(['error' => 'Email ou mot de passe incorrect']);
        return;
    }
    
    $user = $result[0];
    
    // Vérifier le mot de passe
    if (!password_verify($data['password'], $user['password'])) {
        echo json_encode(['error' => 'Email ou mot de passe incorrect']);
        return;
    }
    
    // Vérifier le statut
    if ($user['status'] !== 'active' && $user['role'] !== 'admin') {
        echo json_encode(['error' => 'Votre compte est en attente de validation']);
        return;
    }
    
    // Mettre à jour la dernière connexion
    supabase_request("members?id=eq.{$user['id']}", 'PATCH', [
        'last_login' => date('Y-m-d H:i:s')
    ], true);
    
    // Créer la session
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_name'] = $user['prenom'] . ' ' . $user['nom'];
    $_SESSION['user_role'] = $user['role'];
    $_SESSION['user_avatar'] = $user['avatar'] ?? 'default-avatar.png';
    
    // Journaliser la connexion
    supabase_request('logs', 'POST', [
        'user_id' => $user['id'],
        'action' => 'login',
        'ip_address' => $_SERVER['REMOTE_ADDR'],
        'user_agent' => $_SERVER['HTTP_USER_AGENT']
    ], true);
    
    echo json_encode([
        'success' => true,
        'user' => [
            'id' => $user['id'],
            'name' => $user['prenom'] . ' ' . $user['nom'],
            'email' => $user['email'],
            'role' => $user['role'],
            'avatar' => $user['avatar'] ?? 'default-avatar.png'
        ]
    ]);
}

function handleLogout() {
    if (isset($_SESSION['user_id'])) {
        // Journaliser la déconnexion
        supabase_request('logs', 'POST', [
            'user_id' => $_SESSION['user_id'],
            'action' => 'logout',
            'ip_address' => $_SERVER['REMOTE_ADDR']
        ], true);
    }
    
    session_destroy();
    echo json_encode(['success' => true]);
}

function handleCheck() {
    if (isset($_SESSION['user_id'])) {
        echo json_encode([
            'logged_in' => true,
            'user' => [
                'id' => $_SESSION['user_id'],
                'name' => $_SESSION['user_name'],
                'email' => $_SESSION['user_email'],
                'role' => $_SESSION['user_role'],
                'avatar' => $_SESSION['user_avatar']
            ]
        ]);
    } else {
        echo json_encode(['logged_in' => false]);
    }
}

function handleResetPassword($data) {
    if (!isset($data['email'])) {
        echo json_encode(['error' => 'Email requis']);
        return;
    }
    
    // Vérifier si l'email existe
    $result = supabase_request("members?email=eq.{$data['email']}&select=id");
    
    if (empty($result)) {
        // Pour des raisons de sécurité, on ne dit pas si l'email existe ou non
        echo json_encode(['success' => true, 'message' => 'Si cet email existe, un lien de réinitialisation a été envoyé']);
        return;
    }
    
    $user = $result[0];
    $token = bin2hex(random_bytes(32));
    $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));
    
    // Sauvegarder le token
    supabase_request('password_reset_tokens', 'POST', [
        'user_id' => $user['id'],
        'token' => password_hash($token, PASSWORD_DEFAULT),
        'expires_at' => $expires
    ], true);
    
    // Ici, envoyer un email avec le lien
    $resetLink = SITE_URL . "/reset-password.php?token=" . $token . "&email=" . urlencode($data['email']);
    
    // Log pour le debug (à enlever en production)
    error_log("Reset link: " . $resetLink);
    
    echo json_encode(['success' => true, 'message' => 'Email de réinitialisation envoyé']);
}

function handleChangePassword($data) {
    if (!isset($data['token']) || !isset($data['password']) || !isset($data['email'])) {
        echo json_encode(['error' => 'Données incomplètes']);
        return;
    }
    
    // Vérifier le token
    $tokens = supabase_request(
        "password_reset_tokens?user_id=in.(SELECT id FROM members WHERE email=eq.{$data['email']})&expires_at=gt." . date('Y-m-d H:i:s') . "&used=eq.false&order=created_at.desc&limit=1"
    );
    
    if (empty($tokens)) {
        echo json_encode(['error' => 'Token invalide ou expiré']);
        return;
    }
    
    $tokenData = $tokens[0];
    
    // Mettre à jour le mot de passe
    $hashedPassword = password_hash($data['password'], PASSWORD_DEFAULT);
    supabase_request("members?email=eq.{$data['email']}", 'PATCH', [
        'password' => $hashedPassword
    ], true);
    
    // Marquer le token comme utilisé
    supabase_request("password_reset_tokens?id=eq.{$tokenData['id']}", 'PATCH', [
        'used' => true
    ], true);
    
    echo json_encode(['success' => true]);
}

function supabase_escape($string) {
    return str_replace("'", "''", $string);
}
?>