<?php
declare(strict_types=1);
// Keep legacy root URLs on the same canonical /public/ endpoints and cookie scope.
// 307 preserves the request method and body for API clients following the redirect.
$query = (string)($_SERVER['QUERY_STRING'] ?? '');
if (strpbrk($query, "\r\n") !== false) {
    http_response_code(400);
    exit('Invalid request URL.');
}
header('Location: public/backup-download.php' . ($query === '' ? '' : '?' . $query), true, 307);
exit;
