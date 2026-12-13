<?php

declare(strict_types=1);

/**
 * Comentários dos utentes sobre as salas que usaram.
 * Regras: só sobre requisições do próprio utente, só depois de a requisição ter começado,
 * um comentário por requisição e um limite por hora.
 */

const TIPOS_COMENTARIO = [
    'avaliacao' => 'Avaliação',
    'avaria'    => 'Avaria ou problema',
    'sugestao'  => 'Sugestão',
];

const ESTADOS_COMENTARIO = [
    'aberto'     => 'Aberto',
    'em_analise' => 'Em análise',
    'resolvido'  => 'Resolvido',
];

/**
 * A requisição, se for deste utilizador (null se não existir ou for de outro: nunca se distingue).
 * O "AND r.utilizador_id = ?" é o controlo de acesso (IDOR).
 */
function requisicao_do_utente(int $requisicaoId, int $uid): ?array
{
    $st = db()->prepare(
        'SELECT r.id, r.sala_id, r.data, r.hora_inicio, s.nome AS sala_nome, s.localizacao,
                (TIMESTAMP(r.data, r.hora_inicio) <= NOW()) AS ja_comecou,
                c.id AS comentario_id
         FROM requisicoes r
         JOIN salas s ON s.id = r.sala_id
         LEFT JOIN comentarios c ON c.requisicao_id = r.id
         WHERE r.id = ? AND r.utilizador_id = ?'
    );
    $st->execute([$requisicaoId, $uid]);
    $r = $st->fetch();
    return $r === false ? null : $r;
}

function comentarios_na_ultima_hora(int $uid): int
{
    $st = db()->prepare(
        'SELECT COUNT(*) FROM comentarios
         WHERE utilizador_id = ? AND criado_em > DATE_SUB(NOW(), INTERVAL 1 HOUR)'
    );
    $st->execute([$uid]);
    return (int)$st->fetchColumn();
}

/**
 * Regista o comentário depois de verificar TODAS as regras no servidor.
 * @return string 'ok' | 'nao_encontrada' | 'ainda_nao' | 'ja_existe' | 'limite' | 'invalido'
 */
function criar_comentario(int $uid, int $requisicaoId, string $tipo, ?int $nota, string $texto): string
{
    if (
        !array_key_exists($tipo, TIPOS_COMENTARIO)
        || ($nota !== null && ($nota < 1 || $nota > 5))
        || mb_strlen($texto) < 5 || mb_strlen($texto) > 1000
    ) {
        return 'invalido';
    }

    $req = requisicao_do_utente($requisicaoId, $uid);
    if ($req === null) {
        return 'nao_encontrada';
    }
    if ((int)$req['ja_comecou'] !== 1) {
        return 'ainda_nao';
    }
    if ($req['comentario_id'] !== null) {
        return 'ja_existe';
    }
    if (comentarios_na_ultima_hora($uid) >= (int)cfg('comentarios.max_por_hora', 5)) {
        return 'limite';
    }

    try {
        db()->prepare(
            'INSERT INTO comentarios (requisicao_id, utilizador_id, sala_id, tipo, nota, texto)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$requisicaoId, $uid, (int)$req['sala_id'], $tipo, $nota, $texto]);
    } catch (PDOException $ex) {
        if ($ex->getCode() === '23000') {      // UNIQUE: dois pedidos ao mesmo tempo
            return 'ja_existe';
        }
        throw $ex;
    }

    registar_evento('comentario_criado', $uid, null, 'tipo=' . $tipo . ' sala id=' . (int)$req['sala_id']);
    return 'ok';
}
