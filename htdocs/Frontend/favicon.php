<?php
// Favicon handler - serves the SAO.png file as favicon
// Point to the SAO.png file within the Assests directory
$iconPath = __DIR__ . '/Assests/SAO.png';

// Set proper headers for image
header('Content-Type: image/png');
header('Cache-Control: public, max-age=31536000'); // Cache for 1 year
header('Expires: ' . gmdate('D, d M Y H:i:s', time() + 31536000) . ' GMT');

// Check if file exists
if (file_exists($iconPath)) {
    // Get file size for Content-Length header
    $fileSize = filesize($iconPath);
    header('Content-Length: ' . $fileSize);
    
    // Set ETag for better caching
    $etag = md5_file($iconPath);
    header('ETag: "' . $etag . '"');
    
    // Check if client has cached version
    if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && $_SERVER['HTTP_IF_NONE_MATCH'] === '"' . $etag . '"') {
        http_response_code(304);
        exit;
    }
    
    // Output the image file
    readfile($iconPath);
    exit;
} else {
    // If file doesn't exist, return a 404 with proper headers
    http_response_code(404);
    header('Content-Type: text/plain');
    echo 'Favicon not found at: ' . $iconPath;
    exit;
}
