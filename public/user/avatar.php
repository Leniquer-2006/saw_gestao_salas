<?php
declare(strict_types=1);

require __DIR__ . '/../../includes/inicio.php';

// Proteção IDOR: o ID vem exclusivamente da sessão, nunca da URL (?id=).
$utilizadorId = exigir_autenticacao();

$stmt = db()->prepare('SELECT foto FROM utilizadores WHERE id = ? LIMIT 1');
$stmt->execute([$utilizadorId]);
$linha = $stmt->fetch();

$foto = ($linha && !empty($linha['foto'])) ? basename((string)$linha['foto']) : '';
$caminho = $foto !== ''
    ? rtrim((string)cfg('caminhos.uploads'), '/\\') . DIRECTORY_SEPARATOR . $foto
    : '';

header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');

if ($caminho === '' || !is_file($caminho)) {
    header('Content-Type: image/svg+xml; charset=utf-8');
    echo '<svg xmlns="http://www.w3.org/2000/svg" width="160" height="160" viewBox="0 0 160 160">'
       . '<rect width="160" height="160" rx="80" fill="#071426"/>'
       . '<circle cx="80" cy="60" r="28" fill="#142B49" stroke="#009DFF" stroke-width="3"/>'
       . '<path d="M32 138c8-24 26-36 48-36s40 12 48 36" fill="#142B49" stroke="#009DFF" stroke-width="3" stroke-linecap="round"/>'
       . '</svg>';
    exit;
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = (string)$finfo->file($caminho);
$permitidos = (array)cfg('upload.tipos', ['image/jpeg', 'image/png', 'image/webp']);

if (!in_array($mime, $permitidos, true)) {
    mostrar_erro(403);
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string)filesize($caminho));
readfile($caminho);
exit;
