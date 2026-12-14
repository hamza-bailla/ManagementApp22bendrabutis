<?php
/** Serves the signed-in user's own profile photo from private storage (outside public/). */
$file = avatarFile((int)$user['id']);
if (!is_file($file)) {
    abort(404);
}
header('Content-Type: image/jpeg');
header('Cache-Control: private, max-age=300');
header('Content-Length: ' . filesize($file));
readfile($file);
exit;
