<?php
// api/euris-proxy.php - VERSION AVEC LOGS DÉTAILLÉS
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Cache-Control: no-cache, no-store, must-revalidate');

// Fonction de logging (optionnel - pour debug serveur)
function logDebug($message, $data = null) {
    $timestamp = date('Y-m-d H:i:s');
    $logEntry = "[$timestamp] $message";
    if ($data !== null) {
        $logEntry .= " | Data: " . json_encode($data, JSON_UNESCAPED_UNICODE);
    }
    error_log($logEntry);
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Récupération du token
$token = null;
$headers = getallheaders();

if (isset($headers['Authorization']) && strpos($headers['Authorization'], 'Bearer ') === 0) {
    $token = substr($headers['Authorization'], 7);
    logDebug("✅ Token reçu", ['length' => strlen($token)]);
} else {
    logDebug("❌ Pas de token Authorization");
    http_response_code(401);
    exit(json_encode([
        'error' => 'Authorization header required',
        'message' => 'Le header Authorization avec un token Bearer est requis'
    ]));
}

// Récupération des paramètres
$minLat = $_GET['minLat'] ?? null;
$maxLat = $_GET['maxLat'] ?? null;
$minLon = $_GET['minLon'] ?? null;
$maxLon = $_GET['maxLon'] ?? null;
$pageSize = $_GET['pageSize'] ?? 100;

logDebug("📍 Paramètres reçus", [
    'minLat' => $minLat,
    'maxLat' => $maxLat,
    'minLon' => $minLon,
    'maxLon' => $maxLon,
    'pageSize' => $pageSize
]);

if (!$minLat || !$maxLat || !$minLon || !$maxLon) {
    logDebug("❌ Paramètres manquants");
    http_response_code(400);
    exit(json_encode([
        'error' => 'Missing required parameters',
        'required' => ['minLat', 'maxLat', 'minLon', 'maxLon']
    ]));
}

// Construction URL EuRIS
$eurisUrl = sprintf(
    'https://www.eurisportal.eu/visuris/api/TracksV2/GetTracksByBBoxV2?minLat=%.6f&maxLat=%.6f&minLon=%.6f&maxLon=%.6f&pageSize=%d',
    floatval($minLat),
    floatval($maxLat),
    floatval($minLon),
    floatval($maxLon),
    intval($pageSize)
);

logDebug("🌐 URL EuRIS construite", ['url' => $eurisUrl]);

// Appel à l'API EuRIS
$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL => $eurisUrl,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 30,
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $token,
        'Accept: application/json',
        'User-Agent: TrackShip/1.0 (trackship.bakabi.fr)'
    ]
]);

$startTime = microtime(true);
$response = curl_exec($ch);
$executionTime = round((microtime(true) - $startTime) * 1000, 2);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error = curl_error($ch);
curl_close($ch);

logDebug("📡 Réponse EuRIS", [
    'httpCode' => $httpCode,
    'executionTime' => $executionTime . 'ms',
    'responseLength' => strlen($response)
]);

if ($error) {
    logDebug("❌ Erreur cURL", ['error' => $error]);
    http_response_code(500);
    exit(json_encode([
        'error' => 'Erreur de connexion à l\'API EuRIS',
        'message' => $error
    ]));
}

if ($httpCode !== 200) {
    $errorMessages = [
        401 => 'Token d\'authentification invalide ou expiré',
        403 => 'Accès interdit - permissions insuffisantes',
        404 => 'Service EuRIS non trouvé',
        429 => 'Trop de requêtes - attendez avant de réessayer',
        500 => 'Service EuRIS temporairement indisponible'
    ];
    
    logDebug("❌ Code HTTP non-200", [
        'httpCode' => $httpCode,
        'message' => $errorMessages[$httpCode] ?? 'Erreur inconnue'
    ]);
    
    http_response_code($httpCode);
    exit(json_encode([
        'error' => $errorMessages[$httpCode] ?? 'Erreur API EuRIS',
        'httpStatus' => $httpCode
    ]));
}

// Validation JSON
$data = json_decode($response, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    logDebug("❌ Erreur parsing JSON", [
        'error' => json_last_error_msg(),
        'rawResponse' => substr($response, 0, 500)
    ]);
    http_response_code(500);
    exit(json_encode([
        'error' => 'Réponse invalide de l\'API EuRIS',
        'message' => json_last_error_msg()
    ]));
}

// 🔥 NOUVELLE API EuRIS: la réponse est un objet { items: [...] } au lieu d'un tableau direct
if (is_array($data) && isset($data['items']) && is_array($data['items'])) {
    $tracks = $data['items'];
    logDebug("✅ Tracks reçus de l'API (format items)", ['count' => count($tracks)]);
} elseif (is_array($data) && array_keys($data) === range(0, count($data) - 1)) {
    // Fallback: ancien format (tableau direct)
    $tracks = $data;
    logDebug("✅ Tracks reçus de l'API (ancien format tableau)", ['count' => count($tracks)]);
} else {
    $tracks = [];
    logDebug("⚠️ Format de réponse EuRIS inattendu", [
        'type' => gettype($data),
        'keys' => is_array($data) ? array_keys($data) : 'N/A'
    ]);
}

// 🔥 LOG DES PREMIERS TRACKS BRUTS POUR DEBUG
if (count($tracks) > 0) {
    logDebug("📦 Premier track BRUT (exemple)", $tracks[0]);
}

// Normalisation des propriétés
$tracksNormalisees = array_map(function($track) {
    // 🔥 NOUVELLE API EuRIS: utilise 'latitude'/'longitude' au lieu de 'lat'/'lon'
    $lat = null;
    if (isset($track['latitude'])) {
        $lat = floatval($track['latitude']);
    } elseif (isset($track['lat'])) {
        $lat = floatval($track['lat']);
    }

    $lon = null;
    if (isset($track['longitude'])) {
        $lon = floatval($track['longitude']);
    } elseif (isset($track['lon'])) {
        $lon = floatval($track['lon']);
    }
    
    // trackID est l'identifiant unique
    $trackId = $track['trackID'] ?? null;
    
    // Normalisation cohérente
    $vitesse = isset($track['sog']) ? floatval($track['sog']) : null;
    $cap = isset($track['cog']) ? floatval($track['cog']) : null;
    
    // 🔥 ATTENTION: Vérifier d'où vient la longueur
    // L'API EuRIS peut utiliser 'inlen' (Internal Length)
    $longueur = isset($track['inlen']) ? floatval($track['inlen']) : null;
    
    // Si inlen n'existe pas, essayer 'len' ou 'length'
    if ($longueur === null) {
        $longueur = isset($track['len']) ? floatval($track['len']) : null;
    }
    if ($longueur === null) {
        $longueur = isset($track['length']) ? floatval($track['length']) : null;
    }
    
    // Largeur
    $largeur = isset($track['inbm']) ? floatval($track['inbm']) : null;
    if ($largeur === null) {
        $largeur = isset($track['width']) ? floatval($track['width']) : null;
    }
    
    // Nom par défaut si absent
    $nom = $track['name'] ?? null;
    if (!$nom || trim($nom) === '') {
        $nom = "Track-$trackId";
    }
    
    // 🔥 LOG si longueur suspecte ou manquante
    if ($longueur === null || $longueur <= 0) {
        logDebug("⚠️ Longueur manquante/invalide", [
            'trackId' => $trackId,
            'name' => $nom,
            'inlen' => $track['inlen'] ?? 'absent',
            'len' => $track['len'] ?? 'absent',
            'length' => $track['length'] ?? 'absent',
            'allKeys' => array_keys($track)
        ]);
    }
    
    return [
        // Identifiants
        'trackId' => $trackId,
        'mmsi' => $trackId, // Utilisé comme MMSI pour compatibilité frontend
        
        // Informations du navire
        'name' => $nom,
        'shipName' => $nom,
        'shipType' => 'Navire fluvial',
        
        // Position
        'latitude' => $lat,
        'longitude' => $lon,
        'positionISRS' => $track['positionISRS'] ?? null,
        'positionName' => $track['positionISRSName'] ?? null,
        
        // Mouvement
        'speed' => $vitesse,
        'course' => $cap,
        'moving' => isset($track['moving']) ? $track['moving'] : ($vitesse > 0.5),
        'status' => isset($track['st']) ? intval($track['st']) : null,
        
        // Dimensions
        'length' => $longueur,
        'width' => $largeur,
        'dimA' => isset($track['dimA']) ? intval($track['dimA']) : null,
        'dimB' => isset($track['dimB']) ? intval($track['dimB']) : null,
        'dimC' => isset($track['dimC']) ? intval($track['dimC']) : null,
        'dimD' => isset($track['dimD']) ? intval($track['dimD']) : null,
        
        // Timestamp
        'timestamp' => $track['posTS'] ?? null,
        
        // 🔥 DONNÉES ORIGINALES COMPLÈTES pour debug frontend
        '_original' => $track
    ];
}, $tracks);

// Filtrage: coordonnées et trackID valides
$tracksValides = array_filter($tracksNormalisees, function($track) {
    return $track['latitude'] !== null && 
           $track['longitude'] !== null &&
           $track['trackId'] !== null;
});

$tracksValides = array_values($tracksValides);

// 🔥 STATISTIQUES DÉTAILLÉES
$statsLongueurs = [
    'avec_longueur' => 0,
    'sans_longueur' => 0,
    'longueurs_valeurs' => []
];

foreach ($tracksValides as $track) {
    if ($track['length'] !== null && $track['length'] > 0) {
        $statsLongueurs['avec_longueur']++;
        $statsLongueurs['longueurs_valeurs'][] = $track['length'];
    } else {
        $statsLongueurs['sans_longueur']++;
    }
}

logDebug("📊 Statistiques longueurs", $statsLongueurs);

// Réponse finale
echo json_encode([
    'tracks' => $tracksValides,
    '_metadata' => [
        'timestamp' => date('c'),
        'source' => 'EuRIS API via trackship.bakabi.fr',
        'trackCount' => count($tracksValides),
        'totalReceived' => count($tracks),
        'validTracks' => count($tracksValides),
        'executionTime' => $executionTime . 'ms',
        'statsLongueurs' => $statsLongueurs
    ]
], JSON_UNESCAPED_UNICODE);

logDebug("✅ Réponse envoyée", [
    'tracksCount' => count($tracksValides),
    'executionTime' => $executionTime . 'ms'
]);
?>