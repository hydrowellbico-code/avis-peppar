<?php
require __DIR__ . '/lib.php';
session_set_cookie_params(['httponly' => true, 'secure' => !empty($_SERVER['HTTPS']), 'samesite' => 'Strict']);
session_start();
header('X-Robots-Tag: noindex');
$msg = '';

if (isset($_GET['logout'])) { session_destroy(); header('Location: inbox.php'); exit; }

if (empty($_SESSION['ok'])) {
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pw'])) {
    $fails = $_SESSION['fails'] ?? 0;
    if ($fails >= 8) { sleep(3); }
    if (password_verify((string)$_POST['pw'], $CFG['hash'])) {
      session_regenerate_id(true);
      $_SESSION = ['ok' => true, 'csrf' => bin2hex(random_bytes(16))];
      header('Location: inbox.php'); exit;
    }
    $_SESSION['fails'] = $fails + 1; sleep(1);
    $msg = 'Mot de passe incorrect.';
  }
  ?><!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Ma boîte</title>
  <link href="https://fonts.googleapis.com/css2?family=Rubik:wght@400;600;800&display=swap" rel="stylesheet">
  <style>body{margin:0;min-height:100dvh;display:grid;place-items:center;font:16px Rubik,sans-serif;background:linear-gradient(160deg,#ff3d68,#ff9a3c);padding:16px}
  form{background:#fff;border-radius:24px;padding:28px;width:100%;max-width:360px;box-shadow:0 20px 50px rgba(80,10,30,.25)}h1{margin:0 0 16px;font-size:24px}
  input,button{width:100%;font:16px Rubik,sans-serif;padding:14px;border-radius:14px;border:1px solid #e3d5da;margin-top:8px}button{background:#1d1320;color:#fff;border:0;font-weight:800;cursor:pointer}.e{color:#c0002f}</style></head>
  <body><form method="post"><h1>📥 Ma boîte de messages</h1><label for="pw">Mot de passe</label><input id="pw" type="password" name="pw" autofocus required><button>Ouvrir</button><p class="e"><?= h($msg) ?></p></form></body></html><?php
  exit;
}

// ---- Actions (connecté) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit('CSRF'); }
  $a = $_POST['a'] ?? '';
  $id = (string)($_POST['id'] ?? '');
  if ($a === 'del') with_json('questions.json', fn($qs) => [array_values(array_filter($qs, fn($q) => $q['id'] !== $id)), null]);
  if ($a === 'demo') with_json('questions.json', fn($qs) => [array_values(array_filter($qs, fn($q) => empty($q['demo']))), null]);
  if ($a === 'clear') with_json('questions.json', fn($qs) => [[], null]);
  if ($a === 'seen') with_json('questions.json', fn($qs) => [array_map(fn($q) => $q['id'] === $id ? ['seen' => true] + $q : $q, $qs), null]);
  if ($a === 'allseen') with_json('questions.json', fn($qs) => [array_map(fn($q) => ['seen' => true] + $q, $qs), null]);
  if ($a === 'settings') {
    $name = trim(preg_replace('/[^\p{L}\p{N}_.\-]/u', '', (string)($_POST['name'] ?? '')));
    $prompt = trim(mb_substr((string)($_POST['prompt'] ?? ''), 0, 80));
    with_json('settings.json', fn($s) => [[
      'name' => $name !== '' ? mb_substr($name, 0, 24) : 'moi',
      'prompt' => $prompt !== '' ? $prompt : 'Envoie-moi un message anonyme',
      'open' => !empty($_POST['open']),
    ], null]);
  }
  if (!empty($_POST['ajax'])) { header('Content-Type: application/json'); echo '{"ok":true}'; exit; }
  header('Location: inbox.php'); exit;
}

$S = settings();
$qs = read_json('questions.json');
$new = count(array_filter($qs, fn($q) => empty($q['seen'])));
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$link = $scheme . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/';
$csrf = $_SESSION['csrf'];
function ago(int $t): string {
  $d = time() - $t;
  if ($d < 60) return "à l'instant";
  if ($d < 3600) return 'il y a ' . intdiv($d, 60) . ' min';
  if ($d < 86400) return 'il y a ' . intdiv($d, 3600) . ' h';
  return date('d/m/Y H:i', $t);
}
?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Ma boîte (<?= $new ?>)</title>
<link href="https://fonts.googleapis.com/css2?family=Rubik:wght@400;600;800&display=swap" rel="stylesheet">
<style>
:root{--a:#ff3d68;--b:#ff9a3c;--ink:#1d1320;--mute:#7b6d80;--bg:#fff7f4}
*{box-sizing:border-box}
body{margin:0;font:16px/1.5 Rubik,system-ui,sans-serif;color:var(--ink);background:var(--bg)}
header{background:linear-gradient(160deg,var(--a),var(--b));color:#fff;padding:22px max(5vw,16px) 26px}
header .top{display:flex;justify-content:space-between;align-items:center;gap:12px;max-width:760px;margin:auto}
h1{margin:0;font-size:clamp(26px,5vw,36px);line-height:1.05}
header a{color:#fff;font-size:14px}
.share{max-width:760px;margin:16px auto 0;background:rgba(255,255,255,.18);border-radius:18px;padding:12px;display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.share code{flex:1 1 200px;font:600 15px Rubik,sans-serif;overflow-wrap:anywhere}
button,.btn{font:600 15px Rubik,sans-serif;border:0;border-radius:999px;padding:11px 18px;cursor:pointer;min-height:44px;background:var(--ink);color:#fff}
.light{background:#fff;color:var(--ink)}
main{max-width:760px;margin:auto;padding:22px max(5vw,16px) 60px}
.bar{display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:14px}
.bar h2{margin:0;font-size:20px}
.list{display:grid;gap:12px}
.q{background:#fff;border-radius:20px;padding:16px 18px;box-shadow:0 4px 18px rgba(80,10,30,.07);border:2px solid transparent}
.q.new{border-color:var(--a)}
.q p{margin:0 0 10px;font-size:18px;font-weight:600;white-space:pre-wrap;overflow-wrap:anywhere}
.q .meta{display:flex;gap:8px;align-items:center;flex-wrap:wrap;color:var(--mute);font-size:13px}
.q .meta span{margin-right:auto}
.q .meta button{padding:8px 14px;min-height:38px;font-size:14px}
.tag{font-style:normal;background:#f3e9ec;border-radius:999px;padding:2px 8px}
.ghost{background:#f3e9ec;color:var(--ink)}
.empty{text-align:center;color:var(--mute);background:#fff;border-radius:20px;padding:40px 20px}
details{background:#fff;border-radius:20px;padding:14px 18px;margin-top:22px}
summary{cursor:pointer;font-weight:600}
label{display:block;margin-top:12px;font-size:14px;color:var(--mute)}
input[type=text]{width:100%;font:16px Rubik,sans-serif;padding:12px;border:1px solid #e3d5da;border-radius:12px;margin-top:4px}
.chk{display:flex;gap:8px;align-items:center;color:var(--ink)}
/* Carte à capturer pour les stories */
#story{position:fixed;inset:0;background:rgba(20,8,16,.85);display:none;place-items:center;padding:16px;z-index:9}
#story.on{display:grid}
.sc{width:min(360px,100%);aspect-ratio:9/16;border-radius:28px;background:linear-gradient(160deg,var(--a),var(--b));display:flex;flex-direction:column;justify-content:center;padding:28px}
.sc .bub{background:#fff;border-radius:22px;overflow:hidden}
.sc .bub b{display:block;background:linear-gradient(135deg,var(--a),var(--b));color:#fff;padding:12px 16px;font-size:14px}
.sc .bub p{margin:0;padding:18px 16px 22px;font:800 21px/1.3 Rubik,sans-serif;overflow-wrap:anywhere}
.sc small{color:#fff;text-align:center;margin-top:16px;font-weight:600}
.close{margin-top:14px}
.toast{position:fixed;bottom:18px;left:50%;transform:translateX(-50%);background:var(--ink);color:#fff;padding:10px 18px;border-radius:999px;opacity:0;transition:opacity .2s;pointer-events:none}
.toast.on{opacity:1}
</style>
</head>
<body>
<header>
  <div class="top"><h1>📥 <?= $new ?> nouveau<?= $new > 1 ? 'x' : '' ?> message<?= $new > 1 ? 's' : '' ?></h1><a href="?logout=1">Déconnexion</a></div>
  <div class="share"><code id="lnk"><?= h($link) ?></code><button class="light" id="copy" type="button">Copier mon lien</button></div>
</header>
<main>
  <div class="bar">
    <h2>Messages reçus (<?= count($qs) ?>)</h2>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
    <?php $nd = count(array_filter($qs, fn($q) => !empty($q['demo']))); if ($nd): ?><form method="post"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="a" value="demo"><button class="ghost">Supprimer les <?= $nd ?> exemples</button></form><?php endif; ?>
    <?php if ($new): ?><form method="post"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="a" value="allseen"><button class="ghost">Tout marquer comme lu</button></form><?php endif; ?>
    </div>
  </div>
  <?php if (!$qs): ?>
    <div class="empty"><b>Pas encore de message.</b><br>Partage ton lien dans ta bio Instagram, TikTok ou ton statut WhatsApp pour en recevoir.</div>
  <?php else: ?>
  <div class="list">
    <?php foreach ($qs as $q): ?>
    <div class="q<?= empty($q['seen']) ? ' new' : '' ?>" data-id="<?= h($q['id']) ?>">
      <p><?= h($q['t']) ?></p>
      <div class="meta"><span><?= ago((int)$q['at']) ?><?= !empty($q['demo']) ? ' · <i class="tag">exemple</i>' : '' ?></span>
        <button type="button" class="card-btn">Carte story</button>
        <button type="button" class="ghost cp">Copier</button>
        <button type="button" class="ghost del">Supprimer</button></div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <details>
    <summary>Réglages</summary>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="a" value="settings">
      <label>Ton pseudo affiché<input type="text" name="name" maxlength="24" value="<?= h($S['name']) ?>"></label>
      <label>Ta phrase d'accroche<input type="text" name="prompt" maxlength="80" value="<?= h($S['prompt']) ?>"></label>
      <label class="chk"><input type="checkbox" name="open" value="1" <?= $S['open'] ? 'checked' : '' ?>> Accepter de nouveaux messages</label>
      <p><button>Enregistrer</button></p>
    </form>
    <?php if ($qs): ?>
    <form method="post" id="clr"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="a" value="clear"><button class="ghost" type="button" id="clrb">Tout supprimer</button></form>
    <?php endif; ?>
  </details>
</main>

<div id="story" role="dialog" aria-label="Carte à partager">
  <div style="width:min(360px,100%);text-align:center">
    <div class="sc"><div class="bub"><b><?= h($S['prompt']) ?></b><p id="st"></p></div><small>Message anonyme</small></div>
    <button class="light close" id="sclose" type="button">Fermer</button>
    <p style="color:#fff;font-size:13px">Fais une capture d'écran pour la partager en story.</p>
  </div>
</div>
<div class="toast" id="toast"></div>
<script>
{
const csrf=<?= json_encode($csrf) ?>;
const toast=t=>{const e=document.getElementById('toast');e.textContent=t;e.classList.add('on');setTimeout(()=>e.classList.remove('on'),1600);};
const post=d=>{const b=new FormData();b.append('csrf',csrf);b.append('ajax','1');for(const k in d)b.append(k,d[k]);return fetch('inbox.php',{method:'POST',body:b});};
const copy=async t=>{try{await navigator.clipboard.writeText(t);toast('Copié !');}catch{toast('Copie impossible');}};
document.getElementById('copy').addEventListener('click',()=>copy(document.getElementById('lnk').textContent));
let armed=null;
document.querySelectorAll('.q').forEach(el=>{
  const id=el.dataset.id,txt=el.querySelector('p').textContent;
  const seen=()=>{if(el.classList.contains('new')){el.classList.remove('new');post({a:'seen',id});}};
  el.querySelector('.card-btn').addEventListener('click',()=>{document.getElementById('st').textContent=txt;document.getElementById('story').classList.add('on');seen();});
  el.querySelector('.cp').addEventListener('click',()=>{copy(txt);seen();});
  const d=el.querySelector('.del');
  d.addEventListener('click',async()=>{
    if(armed!==d){armed=d;d.textContent='Confirmer ?';setTimeout(()=>{if(armed===d){armed=null;d.textContent='Supprimer';}},3000);return;}
    await post({a:'del',id});el.remove();toast('Supprimé');
  });
});
const cb=document.getElementById('clrb');
if(cb)cb.addEventListener('click',()=>{if(cb.dataset.arm){document.getElementById('clr').submit();}else{cb.dataset.arm=1;cb.textContent='Sûr ? Clique encore pour tout effacer';}});
document.getElementById('sclose').addEventListener('click',()=>document.getElementById('story').classList.remove('on'));
}
</script>
</body>
</html>
