<?php
// Skapar eller återställer huvudadministratören från kommandoraden (om webbhotellet har SSH):
//   php scripts/create-admin.php namn@exempel.se "ett-langt-losenord"
// Utan SSH: fyll i admin_email och admin_password i config.php i stället.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../app/core.php';
require __DIR__ . '/../app/media.php';
require __DIR__ . '/../app/content.php';
[, $email, $password] = $argv + [null, '', ''];
if (!$email || strlen($password) < 10) { fwrite(STDERR, "Användning: php scripts/create-admin.php <e-post> <lösenord, minst 10 tecken>\n"); exit(1); }
DB::open(true);
$email = mb_strtolower($email);
$hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
$owner = owners()[0] ?? null;
$i = null; foreach (DB::$d['admins'] as $k => $a) if (mb_strtolower($a['email']) === $email) $i = $k;
if ($owner && ($i === null || DB::$d['admins'][$i]['id'] !== $owner['id'])) { fwrite(STDERR, "Det finns redan en huvudadministratör ({$owner['email']}). Lägg till fler i adminpanelen.\n"); exit(1); }
if ($i !== null) DB::$d['admins'][$i] = array_merge(DB::$d['admins'][$i], ['hash' => $hash, 'role' => 'owner', 'status' => 'active']);
else DB::$d['admins'][] = ['id' => id(), 'email' => $email, 'name' => '', 'hash' => $hash, 'role' => 'owner', 'status' => 'active', 'createdAt' => now_iso()];
DB::save();
echo "Klart. $email är huvudadministratör.\n";
