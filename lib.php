<?php
// Helpers partagés : stockage JSON verrouillé, réglages, échappement.
declare(strict_types=1);
const DATA = __DIR__ . '/data';
const MAX_LEN = 300;
const MAX_STORED = 3000;
$CFG = require __DIR__ . '/config.php';
// Clé secrète propre au serveur, créée au premier lancement (jamais dans le code source).
if (!is_dir(DATA)) mkdir(DATA, 0750, true);
$secf = DATA . '/secret.txt';
if (!is_file($secf)) file_put_contents($secf, bin2hex(random_bytes(32)), LOCK_EX);
$CFG['secret'] = trim((string)file_get_contents($secf));

// Import unique des messages d'exemple (seed.json), pour tester la boîte.
if (is_file(__DIR__ . '/seed.json') && !is_file(DATA . '/seeded.flag')) {
  $seed = json_decode((string)file_get_contents(__DIR__ . '/seed.json'), true) ?: [];
  file_put_contents(DATA . '/seeded.flag', (string)time());
  $fp = fopen(DATA . '/questions.json', 'c+'); flock($fp, LOCK_EX);
  $cur = json_decode((string)stream_get_contents($fp), true) ?: [];
  $all = array_merge($cur, $seed);
  usort($all, fn($a, $b) => $b['at'] <=> $a['at']);
  ftruncate($fp, 0); rewind($fp); fwrite($fp, json_encode($all, JSON_UNESCAPED_UNICODE));
  flock($fp, LOCK_UN); fclose($fp);
}

// Correctif unique : resserre les dates des messages d'exemple après la création du site.
if (is_file(DATA . '/questions.json') && !is_file(DATA . '/redated.flag')) {
  file_put_contents(DATA . '/redated.flag', (string)time());
  $fp = fopen(DATA . '/questions.json', 'c+'); flock($fp, LOCK_EX);
  $all = json_decode((string)stream_get_contents($fp), true) ?: [];
  $demo = array_values(array_filter($all, fn($q) => !empty($q['demo'])));
  usort($demo, fn($a, $b) => $a['at'] <=> $b['at']);
  $start = strtotime('2026-12-07 19:50:00 UTC'); $end = time() - 120; $n = count($demo);
  $map = [];
  foreach ($demo as $i => $q) $map[$q['id']] = (int)($start + ($n > 1 ? ($end - $start) * $i / ($n - 1) : 0));
  foreach ($all as &$q) if (isset($map[$q['id']])) $q['at'] = $map[$q['id']];
  unset($q);
  usort($all, fn($a, $b) => $b['at'] <=> $a['at']);
  ftruncate($fp, 0); rewind($fp); fwrite($fp, json_encode($all, JSON_UNESCAPED_UNICODE));
  flock($fp, LOCK_UN); fclose($fp);
}

// Correctif unique : remplace le texte des messages d'exemple par des formulations plus naturelles.
if (is_file(__DIR__ . '/seed2.json') && is_file(DATA . '/questions.json') && !is_file(DATA . '/rewritten.flag')) {
  file_put_contents(DATA . '/rewritten.flag', (string)time());
  $texts = json_decode((string)file_get_contents(__DIR__ . '/seed2.json'), true) ?: [];
  $fp = fopen(DATA . '/questions.json', 'c+'); flock($fp, LOCK_EX);
  $all = json_decode((string)stream_get_contents($fp), true) ?: [];
  $i = 0;
  foreach ($all as &$q) if (!empty($q['demo']) && isset($texts[$i])) $q['t'] = $texts[$i++];
  unset($q);
  ftruncate($fp, 0); rewind($fp); fwrite($fp, json_encode($all, JSON_UNESCAPED_UNICODE));
  flock($fp, LOCK_UN); fclose($fp);
}

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function with_json(string $file, callable $fn, $default = []) {
  if (!is_dir(DATA)) mkdir(DATA, 0750, true);
  $fp = fopen(DATA . "/$file", 'c+');
  flock($fp, LOCK_EX);
  $raw = stream_get_contents($fp);
  $val = $raw ? json_decode($raw, true) : $default;
  if (!is_array($val)) $val = $default;
  [$new, $ret] = $fn($val);
  if ($new !== null) {
    ftruncate($fp, 0); rewind($fp);
    fwrite($fp, json_encode($new, JSON_UNESCAPED_UNICODE));
    fflush($fp);
  }
  flock($fp, LOCK_UN); fclose($fp);
  return $ret;
}
function read_json(string $file, $default = []) { return with_json($file, fn($v) => [null, $v], $default); }

function settings(): array {
  $s = read_json('settings.json');
  return [
    'name'   => $s['name']   ?? 'moi',
    'prompt' => $s['prompt'] ?? 'Envoie-moi un message anonyme',
    'open'   => $s['open']   ?? true,
  ];
}
