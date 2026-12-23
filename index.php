<?php
// index.php - router for PHP built-in server
// Serves React build (frontend/dist) + API (api.php)
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$uri = $uri ?: '/';

// API
if ($uri === '/api.php') {
    require __DIR__ . '/api.php';
    return true;
}

// Serve existing static files from project root (e.g. status.php, run_web.php) if requested directly
$rootFile = __DIR__ . $uri;
if ($uri !== '/' && is_file($rootFile)) {
    $ext = strtolower(pathinfo($rootFile, PATHINFO_EXTENSION));
    $static = ['css'=>'text/css','js'=>'application/javascript','json'=>'application/json','png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','svg'=>'image/svg+xml','ico'=>'image/x-icon','txt'=>'text/plain','map'=>'application/json'];
    if (isset($static[$ext])) {
        header('Content-Type: ' . $static[$ext]);
        readfile($rootFile);
        return true;
    }
    return false; // let php built-in server handle .php etc
}

// Serve React build
$dist = __DIR__ . '/frontend/dist';
$distFile = realpath($dist . $uri);
$distRoot = realpath($dist);
if ($distRoot && $distFile && strpos($distFile, $distRoot) === 0 && is_file($distFile)) {
    $ext = strtolower(pathinfo($distFile, PATHINFO_EXTENSION));
    $types = ['css'=>'text/css','js'=>'application/javascript','json'=>'application/json','png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','svg'=>'image/svg+xml','ico'=>'image/x-icon','txt'=>'text/plain','map'=>'application/json','woff'=>'font/woff','woff2'=>'font/woff2'];
    if (isset($types[$ext])) header('Content-Type: ' . $types[$ext]);
    readfile($distFile);
    return true;
}

// SPA fallback
$index = $dist . '/index.html';
if (is_file($index)) {
    header('Content-Type: text/html; charset=utf-8');
    readfile($index);
    return true;
}

http_response_code(503);
header('Content-Type: text/plain; charset=utf-8');
echo "Frontend not built. Run: cd frontend && npm install && npm run build";
return true;
