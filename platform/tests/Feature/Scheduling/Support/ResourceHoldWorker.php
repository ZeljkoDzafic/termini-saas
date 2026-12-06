<?php

declare(strict_types=1);

/**
 * Samostalan (ne-Laravel) PHP skript koji simulira KONKURENTNU rezervaciju istog resursa u istom
 * terminu, spojen na istu Postgres bazu preko sirovog PDO-a. Pokrece ga
 * tests/Feature/Scheduling/BookingConcurrencyTest kroz proc_open kao ODVOJEN OS proces — jedini
 * nacin da se u jednom (sinhronom) PHPUnit procesu dobije STVARNA konkurentnost dvije transakcije,
 * a ne samo sekvencijalna simulacija (docs/TESTING.md "booking/resource reservation" zahtjev:
 * "testirano kroz stvarnu konkurenciju (dvije paralelne transakcije), ne sekvencijalno").
 *
 * Protokol (jednosmjeran signal preko fajla, bez potrebe za IPC bibliotekom):
 *   1. Otvori transakciju i upise red u appointment_resources ZA DATI appointment/resource/slot,
 *      ali je NE commituje odmah.
 *   2. Upise "1" u $readyFile — glavni test proces zna da red POSTOJI ALI JOS NIJE COMMITOVAN,
 *      pa BookingService::confirm() u glavnom procesu (koji cita samo COMMITOVANE redove pod
 *      READ COMMITTED izolacijom) i dalje vidi slot kao "slobodan" i pokusava INSERT — taj INSERT
 *      se BLOKIRA na nivou Postgres indeksa (EXCLUDE USING gist) dok ne prodje korak 3 ispod.
 *   3. Nakon kratke pauze (dovoljno da glavni proces stigne do svog INSERT-a i blokira se na
 *      njemu), commituje. Blokirani INSERT u glavnom procesu se tad budi i Postgres ga odbija sa
 *      SQLSTATE 23P01 (exclusion_violation) jer red sad STVARNO postoji.
 *
 * Argumenti (JSON preko argv[1]): host, port, database, username, password, appointment_id,
 * resource_id, slot_start (ISO8601), slot_end (ISO8601), ready_file, hold_seconds.
 */
/**
 * @var array{host: string, port: int|string, database: string, username: string, password: string,
 *     appointment_id: string, resource_id: string, slot_start: string, slot_end: string,
 *     ready_file: string, hold_seconds: float} $config
 */
$config = json_decode($argv[1] ?? '', true, flags: JSON_THROW_ON_ERROR);

$dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s', $config['host'], $config['port'], $config['database']);
$pdo = new PDO($dsn, $config['username'], $config['password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

$pdo->beginTransaction();

$id = sprintf(
    '%s-%s-%s-%s-%s',
    bin2hex(random_bytes(4)),
    bin2hex(random_bytes(2)),
    bin2hex(random_bytes(2)),
    bin2hex(random_bytes(2)),
    bin2hex(random_bytes(6)),
);

$statement = $pdo->prepare(
    'INSERT INTO appointment_resources (id, appointment_id, resource_id, slot, active) '.
    "VALUES (:id, :appointment_id, :resource_id, tstzrange(:slot_start, :slot_end, '[)'), true)"
);
$statement->execute([
    'id' => $id,
    'appointment_id' => $config['appointment_id'],
    'resource_id' => $config['resource_id'],
    'slot_start' => $config['slot_start'],
    'slot_end' => $config['slot_end'],
]);

file_put_contents($config['ready_file'], '1');

usleep((int) ($config['hold_seconds'] * 1_000_000));

$pdo->commit();

echo "committed\n";
