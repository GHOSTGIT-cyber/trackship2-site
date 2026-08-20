<?php
// api/geocode-proxy.php - Proxy de géocodage (Nominatim ne renvoie pas d'en-têtes CORS,
// donc un fetch() direct depuis le navigateur est bloqué)
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Cache-Control: no-cache, no-store, must-revalidate');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

$q = trim($_GET['q'] ?? '');

if ($q === '') {
    http_response_code(400);
    exit(json_encode(['error' => 'Paramètre q (adresse) requis']));
}

$url = 'https://nominatim.openstreetmap.org/search?format=json&limit=1&q=' . urlencode($q);

$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL => $url,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 10,
    CURLOPT_HTTPHEADER => [
        'Accept: application/json',
        // Nominatim exige un User-Agent identifiant l'application
        'User-Agent: TrackShip-Demo/1.0 (trackship2.bakabi.fr; contact: bakabi06@gmail.com)'
    ]
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error = curl_error($ch);
curl_close($ch);

if ($error) {
    http_response_code(500);
    exit(json_encode([
        'error' => 'Erreur de connexion au service de géocodage',
        'message' => $error
    ]));
}

if ($httpCode !== 200) {
    http_response_code($httpCode);
    exit(json_encode([
        'error' => 'Erreur du service de géocodage',
        'httpStatus' => $httpCode
    ]));
}

http_response_code(200);
echo $response;
