<?php
declare(strict_types=1);

/**
 * Gestão segura de uploads de avatar.
 *  - Verifica tamanho máximo e MIME real via finfo (não confia na extensão/Content-Type);
 *  - Valida dimensões com getimagesize;
 *  - Reprocessa a imagem com GD (quando disponível) para remover metadados/payloads;
 *  - Gera nome aleatório com random_bytes e impede path traversal com basename().
 */

/**
 * Processa o upload de um avatar e devolve ['ok' => bool, 'ficheiro' => ?string, 'erro' => ?string].
 *
 * @return array{ok: bool, ficheiro: ?string, erro: ?string}
 */
function processar_upload_avatar(string $campo = 'avatar'): array
{
    if (!isset($_FILES[$campo]) || !is_array($_FILES[$campo])) {
        return ['ok' => false, 'ficheiro' => null, 'erro' => 'Nenhum ficheiro enviado.'];
    }

    $file = $_FILES[$campo];
    $erro = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($erro !== UPLOAD_ERR_OK) {
        $msg = match ($erro) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'O ficheiro excede o tamanho máximo permitido.',
            UPLOAD_ERR_NO_FILE                        => 'Selecione uma imagem para enviar.',
            default                                   => 'Erro ao receber o ficheiro.',
        };
        return ['ok' => false, 'ficheiro' => null, 'erro' => $msg];
    }

    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'ficheiro' => null, 'erro' => 'Upload inválido.'];
    }

    $maxBytes = (int)cfg('upload.max_bytes', 2097152);
    $tamanho = (int)($file['size'] ?? 0);
    if ($tamanho <= 0 || $tamanho > $maxBytes) {
        return ['ok' => false, 'ficheiro' => null, 'erro' => 'A imagem deve ter no máximo 2 MB.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$finfo->file($tmp);
    $tiposPermitidos = (array)cfg('upload.tipos', ['image/jpeg', 'image/png', 'image/webp']);

    if (!in_array($mime, $tiposPermitidos, true)) {
        return ['ok' => false, 'ficheiro' => null, 'erro' => 'Formato inválido. Use apenas JPEG, PNG ou WebP.'];
    }

    $infoImg = @getimagesize($tmp);
    if ($infoImg === false || empty($infoImg[0]) || empty($infoImg[1])) {
        return ['ok' => false, 'ficheiro' => null, 'erro' => 'O ficheiro não é uma imagem válida.'];
    }
    if ($infoImg[0] > 4096 || $infoImg[1] > 4096) {
        return ['ok' => false, 'ficheiro' => null, 'erro' => 'Dimensões máximas permitidas: 4096x4096 px.'];
    }

    $extensoes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    $ext = $extensoes[$mime] ?? null;
    if ($ext === null) {
        return ['ok' => false, 'ficheiro' => null, 'erro' => 'Tipo de imagem não suportado.'];
    }

    $pastaUploads = rtrim((string)cfg('caminhos.uploads'), '/\\');
    if (!is_dir($pastaUploads) && !mkdir($pastaUploads, 0750, true) && !is_dir($pastaUploads)) {
        return ['ok' => false, 'ficheiro' => null, 'erro' => 'Não foi possível preparar a pasta de uploads.'];
    }

    $nomeDestino = bin2hex(random_bytes(16)) . '.' . $ext;
    $caminhoDestino = $pastaUploads . DIRECTORY_SEPARATOR . $nomeDestino;

    $guardado = false;
    if (extension_loaded('gd')) {
        $img = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($tmp),
            'image/png'  => @imagecreatefrompng($tmp),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmp) : false,
            default      => false,
        };

        if ($img !== false) {
            if ($mime === 'image/png') {
                imagealphablending($img, false);
                imagesavealpha($img, true);
            }
            $guardado = match ($mime) {
                'image/jpeg' => imagejpeg($img, $caminhoDestino, 90),
                'image/png'  => imagepng($img, $caminhoDestino, 6),
                'image/webp' => function_exists('imagewebp') ? imagewebp($img, $caminhoDestino, 90) : false,
                default      => false,
            };
            imagedestroy($img);
        }
    }

    if (!$guardado && !move_uploaded_file($tmp, $caminhoDestino)) {
        return ['ok' => false, 'ficheiro' => null, 'erro' => 'Falha ao guardar a imagem no servidor.'];
    }

    return ['ok' => true, 'ficheiro' => $nomeDestino, 'erro' => null];
}

/**
 * Remove com segurança um ficheiro de avatar antigo da pasta de uploads.
 */
function apagar_avatar(?string $nomeFicheiro): void
{
    if ($nomeFicheiro === null || $nomeFicheiro === '') {
        return;
    }
    $seguro = basename($nomeFicheiro);
    $caminho = rtrim((string)cfg('caminhos.uploads'), '/\\') . DIRECTORY_SEPARATOR . $seguro;
    if (is_file($caminho)) {
        @unlink($caminho);
    }
}
