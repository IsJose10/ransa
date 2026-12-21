<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../conexion_sin.php';

$apply = in_array('--apply', $argv, true);
$users = $dbmy->Execute('SELECT id, clave FROM usuarios');
if (!$users) {
    fwrite(STDERR, "No se pudieron leer las credenciales de usuario.\n");
    exit(1);
}

$plainPasswords = [];
while (!$users->EOF) {
    $password = (string) $users->fields['clave'];
    if ($password !== '' && password_get_info($password)['algo'] === null) {
        $plainPasswords[] = [
            'id' => (int) $users->fields['id'],
            'password' => $password,
        ];
    }
    $users->MoveNext();
}

if (!$apply) {
    fwrite(STDOUT, count($plainPasswords) . " credenciales requieren conversión. No se hicieron cambios; vuelva a ejecutar con --apply después de respaldar la tabla usuarios.\n");
    exit(0);
}

$dbmy->StartTrans();
foreach ($plainPasswords as $legacyPassword) {
    $hash = password_hash($legacyPassword['password'], PASSWORD_DEFAULT);
    if ($hash === false || !$dbmy->Execute(
        'UPDATE usuarios SET clave = ? WHERE id = ? AND clave = ?',
        [$hash, $legacyPassword['id'], $legacyPassword['password']]
    )) {
        $dbmy->FailTrans();
        $dbmy->CompleteTrans();
        fwrite(STDERR, "No se pudo completar la conversión; se revirtió la transacción.\n");
        exit(1);
    }
}

if (!$dbmy->CompleteTrans()) {
    fwrite(STDERR, "No se pudo confirmar la conversión de credenciales.\n");
    exit(1);
}

fwrite(STDOUT, count($plainPasswords) . " credenciales convertidas.\n");
