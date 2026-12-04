<?php
/**
 * Serves files for TFM direct links (preview, "Open") when the root is outside DOCUMENT_ROOT.
 * URL: raw.php?f=/<path relative to root>. Same access check as TFM (config.php).
 */

define('APP_TITLE', 'Tiny File Manager');
require __DIR__ . '/config.php';

while (ob_get_level() > 0) {
    ob_end_clean();
}
// Long media requests must not block TFM pages on the session lock
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

function tinyfm_raw_fail($code)
{
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    echo $code === 404 ? 'Not found' : 'Forbidden';
    exit;
}

// Filenames are not URL-encoded by TFM, so take the raw query after "f="
$qs = isset($_SERVER['QUERY_STRING']) ? (string)$_SERVER['QUERY_STRING'] : '';
$rel = strpos($qs, 'f=') === 0 ? rawurldecode(substr($qs, 2)) : (isset($_GET['f']) ? (string)$_GET['f'] : '');
$rel = trim(str_replace('\\', '/', $rel), '/');
if ($rel === '' || strpos($rel, "\0") !== false || in_array('..', explode('/', $rel), true)) {
    tinyfm_raw_fail(403);
}

$path = rtrim(str_replace('\\', '/', (string)$root_path), '/') . '/' . $rel;
if (is_dir($path)) {
    header('Location: ' . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/')
        . '/tinyfilemanager.php?p=' . rawurlencode($rel));
    exit;
}
if (!is_file($path)) {
    tinyfm_raw_fail(404);
}
if (!is_readable($path)) {
    tinyfm_raw_fail(403);
}

$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$types = array(
    'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif',
    'webp' => 'image/webp', 'avif' => 'image/avif', 'bmp' => 'image/bmp', 'ico' => 'image/x-icon',
    'svg' => 'image/svg+xml', 'mp4' => 'video/mp4', 'm4v' => 'video/mp4', 'webm' => 'video/webm',
    'ogv' => 'video/ogg', 'mov' => 'video/quicktime', 'mkv' => 'video/x-matroska', 'avi' => 'video/x-msvideo',
    '3gp' => 'video/3gpp', 'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'aac' => 'audio/aac',
    'ogg' => 'audio/ogg', 'oga' => 'audio/ogg', 'opus' => 'audio/ogg', 'wav' => 'audio/wav',
    'flac' => 'audio/flac', 'pdf' => 'application/pdf', 'txt' => 'text/plain', 'log' => 'text/plain',
);
if (isset($types[$ext])) {
    $mime = $types[$ext];
} else {
    $mime = function_exists('mime_content_type') ? @mime_content_type($path) : false;
    if (!is_string($mime) || $mime === '') {
        $mime = 'application/octet-stream';
    }
}
if (strpos($mime, 'text/') === 0 && stripos($mime, 'charset') === false) {
    $mime .= '; charset=utf-8';
}

$size = (int)filesize($path);
$mtime = (int)filemtime($path);
$name = basename($path);

header('Content-Type: ' . $mime);
header('X-Content-Type-Options: nosniff');
// HTML/SVG opened via "Open" must not run scripts in the MajorDoMo origin; Chrome cannot show PDF when sandboxed
if ($mime !== 'application/pdf') {
    header('Content-Security-Policy: sandbox');
}
header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($name));
header('Accept-Ranges: bytes');
header('Cache-Control: private, no-cache');
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');

if (isset($_SERVER['HTTP_IF_MODIFIED_SINCE']) && !isset($_SERVER['HTTP_RANGE'])
    && strtotime($_SERVER['HTTP_IF_MODIFIED_SINCE']) === $mtime
) {
    http_response_code(304);
    exit;
}

$start = 0;
$end = $size - 1;
if (isset($_SERVER['HTTP_RANGE']) && $size > 0) {
    if (!preg_match('/^bytes=(\d*)-(\d*)$/', trim($_SERVER['HTTP_RANGE']), $m) || ($m[1] === '' && $m[2] === '')) {
        http_response_code(416);
        header('Content-Range: bytes */' . $size);
        exit;
    }
    if ($m[1] === '') {
        $start = max(0, $size - (int)$m[2]);
    } else {
        $start = (int)$m[1];
        if ($m[2] !== '') {
            $end = min((int)$m[2], $size - 1);
        }
    }
    if ($start > $end || $start >= $size) {
        http_response_code(416);
        header('Content-Range: bytes */' . $size);
        exit;
    }
    http_response_code(206);
    header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
}
$length = $size > 0 ? $end - $start + 1 : 0;
header('Content-Length: ' . $length);

if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'HEAD') {
    exit;
}

@set_time_limit(0);
$fh = @fopen($path, 'rb');
if ($fh === false) {
    exit;
}
if ($start > 0) {
    fseek($fh, $start);
}
$left = $length;
while ($left > 0 && !feof($fh) && !connection_aborted()) {
    $chunk = fread($fh, (int)min(65536, $left));
    if ($chunk === false || $chunk === '') {
        break;
    }
    echo $chunk;
    $left -= strlen($chunk);
    flush();
}
fclose($fh);
