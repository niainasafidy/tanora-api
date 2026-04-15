<?php

 
function setCorsHeaders(): void {

    $allowed = ['http://localhost:5173', 'http://localhost:3000', 'http://127.0.0.1:5173',  'https://tanorachangemakersassoc.netlify.app',];
    $origin  = $_SERVER['HTTP_ORIGIN'] ?? '';
    if (in_array($origin, $allowed)) {
        header("Access-Control-Allow-Origin: $origin");
    } else {
       
        header('Access-Control-Allow-Origin: *');
    }
 
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    header('Access-Control-Allow-Credentials: true');
    header('Content-Type: application/json; charset=utf-8');
 
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(200);
        exit;
    }
}
 
function respond(mixed $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
 
function respondError(string $message, int $code = 400): void {
    respond(['error' => $message], $code);
}
 

define('JWT_SECRET', 'CHANGE_THIS_tanora2026_xK9mP2qR7wL4');
define('JWT_EXPIRY', 60 * 60 * 8); 
 
function createToken(int $adminId, string $email): string {
    $header  = rtrim(base64_encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'])), '=');
    $payload = rtrim(base64_encode(json_encode([
        'sub'   => $adminId,
        'email' => $email,
        'iat'   => time(),
        'exp'   => time() + JWT_EXPIRY,
    ])), '=');
    $sig = rtrim(base64_encode(hash_hmac('sha256', "$header.$payload", JWT_SECRET, true)), '=');
    return "$header.$payload.$sig";
}
 
function verifyToken(string $token): ?array {
    $parts = explode('.', $token);
    if (count($parts) !== 3) return null;
    [$header, $payload, $sig] = $parts;
    $expected = rtrim(base64_encode(hash_hmac('sha256', "$header.$payload", JWT_SECRET, true)), '=');
    if (!hash_equals($expected, $sig)) return null;
    $data = json_decode(base64_decode($payload), true);
    if (!$data || $data['exp'] < time()) return null;
    return $data;
}
 
function requireAuth(): array {
    $header = '';

    if (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
        $header = $_SERVER['HTTP_AUTHORIZATION'];
    } elseif (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $header = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    } else {

        $allHeaders = function_exists('apache_request_headers') 
            ? apache_request_headers() 
            : [];
        $header = $allHeaders['Authorization'] ?? $allHeaders['authorization'] ?? '';
    }

    $token = str_replace('Bearer ', '', $header);
    $data  = verifyToken($token);

    if (!$data) {
        respondError('Unauthorized — please log in again', 401);
    }
    return $data;
}

// ── Cloudinary Config ─────────────────────────────────────
define('CLOUDINARY_CLOUD_NAME', 'dav9y6ygz');
define('CLOUDINARY_API_KEY',    '161483249999494');
define('CLOUDINARY_API_SECRET', 'MJJuZtjgZcEx5A_Sw4vqTi2qaq0');
define('CLOUDINARY_FOLDER',     'tanora'); // optional folder name

function uploadToCloudinary(string $tmpPath, string $mimeType): array {
    $timestamp = time();
    $folder    = CLOUDINARY_FOLDER;

    // Signature must include all params alphabetically
    $sigString = "folder={$folder}&timestamp={$timestamp}" . CLOUDINARY_API_SECRET;
    $signature = sha1($sigString);

    $curl = curl_init();
    curl_setopt_array($curl, [
        CURLOPT_URL            => "https://api.cloudinary.com/v1_1/" . CLOUDINARY_CLOUD_NAME . "/image/upload",
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => [
            'file'      => new CURLFile($tmpPath, $mimeType),
            'api_key'   => CLOUDINARY_API_KEY,
            'timestamp' => $timestamp,
            'folder'    => $folder,
            'signature' => $signature,
        ],
    ]);

    $response = curl_exec($curl);
    $error    = curl_error($curl);
    curl_close($curl);

    if ($error) throw new Exception("Cloudinary cURL error: $error");

    $result = json_decode($response, true);
    if (empty($result['secure_url'])) {
        throw new Exception("Cloudinary upload failed: " . json_encode($result));
    }

    return $result; // contains secure_url, public_id, width, height, etc.
}

function deleteFromCloudinary(string $publicId): void {
    $timestamp = time();
    $signature = sha1("public_id={$publicId}&timestamp={$timestamp}" . CLOUDINARY_API_SECRET);

    $curl = curl_init();
    curl_setopt_array($curl, [
        CURLOPT_URL            => "https://api.cloudinary.com/v1_1/" . CLOUDINARY_CLOUD_NAME . "/image/destroy",
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => [
            'public_id' => $publicId,
            'api_key'   => CLOUDINARY_API_KEY,
            'timestamp' => $timestamp,
            'signature' => $signature,
        ],
    ]);

    curl_exec($curl);
    curl_close($curl);
}