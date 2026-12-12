<?php

declare(strict_types=1);

/**
 * Samostalan (ne-Laravel) PHP skript za race test kapaciteta grupnog termina (ADR T-0001 korak 4). Kao
 * ResourceHoldWorker, spojen na istu bazu preko sirovog PDO-a kao ODVOJEN OS proces: otvara transakciju, zakljuca red
 * sesije (`FOR UPDATE`, isto sto radi GroupSessionService::join) i upise polaznika, ali ga ne commituje odmah.
 *
 * Protokol: 1) BEGIN + SELECT ... FOR UPDATE nad sesijom, 2) INSERT polaznika (nekomitovan), 3) upis u $readyFile,
 * 4) pauza `hold_seconds`, 5) COMMIT. Glavni proces u medjuvremenu poziva GroupSessionService::join: njegov
 * `FOR UPDATE` se BLOKIRA do commita, a poslije toga vidi popunjenu sesiju i baca GroupSessionFullException.
 *
 * Argumenti (JSON preko argv[1]): host, port, database, username, password, appointment_id, organization_id,
 * patient_identity_id, ready_file, hold_seconds.
 */
/**
 * @var array{host: string, port: int|string, database: string, username: string, password: string,
 *     appointment_id: string, organization_id: string, patient_identity_id: string, ready_file: string, hold_seconds: float} $config
 */
$config = json_decode($argv[1] ?? '', true, flags: JSON_THROW_ON_ERROR);

$pdo = new PDO(
    sprintf('pgsql:host=%s;port=%s;dbname=%s', $config['host'], $config['port'], $config['database']),
    $config['username'],
    $config['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);

$pdo->beginTransaction();

$lock = $pdo->prepare('SELECT id FROM appointments WHERE id = :id FOR UPDATE');
$lock->execute(['id' => $config['appointment_id']]);

$insert = $pdo->prepare(
    'INSERT INTO appointment_attendees (id, organization_id, appointment_id, patient_identity_id, status) '.
    "VALUES (:id, :organization_id, :appointment_id, :patient_identity_id, 'booked')"
);
$insert->execute([
    'id' => sprintf('%s-%s-%s-%s-%s', bin2hex(random_bytes(4)), bin2hex(random_bytes(2)), '4'.substr(bin2hex(random_bytes(2)), 1), '8'.substr(bin2hex(random_bytes(2)), 1), bin2hex(random_bytes(6))),
    'organization_id' => $config['organization_id'],
    'appointment_id' => $config['appointment_id'],
    'patient_identity_id' => $config['patient_identity_id'],
]);

file_put_contents($config['ready_file'], '1');

usleep((int) ($config['hold_seconds'] * 1_000_000));

$pdo->commit();

echo "committed\n";
