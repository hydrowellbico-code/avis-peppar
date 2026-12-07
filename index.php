<?php
require __DIR__ . '/lib.php';
$S = settings();

// ---- Envoi d'un message (POST JSON) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  header('Content-Type: application/json; charset=utf-8');
  $text = trim((string)($_POST['q'] ?? ''));
  if (($_POST['website'] ?? '') !== '') { echo json_encode(['ok' => true]); exit; } // piège à robots
  if (!$S['open']) { http_response_code(403); echo json_encode(['err' => 'La boîte est fermée pour le moment.']); exit; }
  if ($text === '' || mb_strlen($text) > MAX_LEN) { http_response_code(400); echo json_encode(['err' => 'Écris entre 1 et ' . MAX_LEN . ' caractères.']); exit; }

  // Limite anti-spam : empreinte de l'IP salée par jour, jamais stockée avec le message.
  $key = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . date('Y-m-d') . $CFG['secret']);
  $now = time();
  $blocked = with_json('rl.json', function ($rl) use ($key, $now) {
    foreach ($rl as $k => $ts) { $rl[$k] = array_values(array_filter($ts, fn($t) => $t > $now - 600)); if (!$rl[$k]) unset($rl[$k]); }
    $mine = $rl[$key] ?? [];
    if (count($mine) >= 5) return [$rl, true];
    $mine[] = $now; $rl[$key] = $mine;
    return [$rl, false];
  });
  if ($blocked) { http_response_code(429); echo json_encode(['err' => 'Doucement ! Réessaie dans quelques minutes.']); exit; }

  with_json('questions.json', function ($qs) use ($text, $now) {
    array_unshift($qs, ['id' => bin2hex(random_bytes(6)), 't' => $text, 'at' => $now, 'seen' => false]);
    return [array_slice($qs, 0, MAX_STORED), null];
  });
  echo json_encode(['ok' => true]); exit;
}
?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Message anonyme pour <?= h($S['name']) ?></title>
<meta name="description" content="<?= h($S['prompt']) ?> — 100 % anonyme.">
<meta property="og:title" content="<?= h($S['prompt']) ?>">
<meta property="og:description" content="Envoie un message anonyme à <?= h($S['name']) ?>.">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Rubik:wght@400;600;800&display=swap" rel="stylesheet">
<style>
:root{--a:#ff3d68;--b:#ff9a3c;--ink:#1d1320;--mute:#7b6d80}
*{box-sizing:border-box}
body{margin:0;min-height:100dvh;font:16px/1.5 Rubik,system-ui,sans-serif;color:var(--ink);
  background:linear-gradient(160deg,var(--a),var(--b));display:flex;flex-direction:column;align-items:center;padding:28px 16px}
.wrap{width:100%;max-width:440px;margin:auto 0}
.card{background:#fff;border-radius:28px;overflow:hidden;box-shadow:0 24px 60px rgba(80,10,30,.28)}
.head{display:flex;gap:12px;align-items:center;padding:18px 20px;background:#fff}
.av{width:46px;height:46px;border-radius:50%;background:linear-gradient(135deg,var(--a),var(--b));display:grid;place-items:center;color:#fff;font-weight:800;font-size:20px;flex:none}
.who small{display:block;color:var(--mute);font-size:13px}.who b{font-size:17px}
form{position:relative;background:#fff5f2;padding:4px 20px 18px}
textarea{width:100%;min-height:150px;border:0;background:transparent;resize:none;font:600 20px/1.4 Rubik,sans-serif;color:var(--ink);padding:14px 0;outline:none}
textarea::placeholder{color:#c9a9b2}
.row{display:flex;justify-content:space-between;align-items:center}
.dice{border:0;background:#fff;border-radius:50%;width:44px;height:44px;font-size:22px;cursor:pointer;box-shadow:0 3px 10px rgba(0,0,0,.08)}
.dice:active{transform:scale(.92)}
.count{color:var(--mute);font-size:13px}
.send{display:block;width:100%;margin-top:16px;padding:17px;border:0;border-radius:999px;background:var(--ink);color:#fff;font:800 17px Rubik,sans-serif;cursor:pointer}
.send:disabled{opacity:.45}.send:focus-visible,.dice:focus-visible{outline:3px solid #fff;outline-offset:3px}
.lock{color:#fff;text-align:center;font-weight:600;margin:16px 0 0}
.err{color:#c0002f;font-size:14px;min-height:20px;margin:8px 4px 0}
.hp{position:absolute;left:-9999px}
.done{display:none;text-align:center;color:#fff}.done h2{font-size:34px;line-height:1.1;margin:10px 0}
.done .big{font-size:64px}
.again{margin-top:18px;background:#fff;color:var(--ink)}
.closed{background:#fff;border-radius:24px;padding:28px;text-align:center}
@media (prefers-reduced-motion:no-preference){.card,.done{animation:pop .35s ease-out}@keyframes pop{from{transform:translateY(12px) scale(.98);opacity:0}}}
</style>
</head>
<body>
<div class="wrap">
<?php if (!$S['open']): ?>
  <div class="closed"><b>La boîte de <?= h($S['name']) ?> est fermée pour le moment.</b><p>Reviens plus tard 👋</p></div>
<?php else: ?>
  <div id="ask">
    <div class="card">
      <div class="head">
        <div class="av"><?= h(mb_strtoupper(mb_substr($S['name'], 0, 1))) ?></div>
        <div class="who"><small>@<?= h($S['name']) ?></small><b><?= h($S['prompt']) ?></b></div>
      </div>
      <form id="f">
        <textarea id="q" name="q" maxlength="<?= MAX_LEN ?>" placeholder="Écris ton message anonyme ici…" required></textarea>
        <input class="hp" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
        <div class="row"><span class="count" id="c">0 / <?= MAX_LEN ?></span><button type="button" class="dice" id="dice" aria-label="Idée de question au hasard">🎲</button></div>
      </form>
    </div>
    <p class="err" id="err" role="alert" style="color:#fff"></p>
    <button class="send" id="send" form="f" type="submit">Envoyer</button>
    <p class="lock">🔒 Anonyme : ton nom n'est jamais demandé ni enregistré</p>
  </div>
  <div class="done" id="done">
    <div class="big">✉️</div>
    <h2>Envoyé !</h2>
    <p>Ton message est arrivé, en toute discrétion.</p>
    <button class="send again" id="again" type="button">Envoyer un autre message</button>
  </div>
<?php endif; ?>
</div>
<script>
{
const f=document.getElementById('f');
if(f){
const q=document.getElementById('q'),c=document.getElementById('c'),err=document.getElementById('err'),send=document.getElementById('send');
const ideas=["Qu'est-ce que tu penses vraiment de moi ?","C'est quoi ton plus grand rêve ?","Une chose que personne ne sait sur toi ?","Tu as un crush en ce moment ?","Ton meilleur souvenir de cette année ?","Si tu pouvais changer une chose dans ta vie ?","Ta chanson du moment ?","Qui t'inspire le plus ?","Tu te vois où dans 5 ans ?","Ton plus gros regret ?","Ce que tu détestes chez les gens ?","Ton plat préféré ?"];
const upd=()=>{c.textContent=q.value.length+' / '+q.maxLength;};
q.addEventListener('input',upd);
document.getElementById('dice').addEventListener('click',()=>{q.value=ideas[Math.floor(Math.random()*ideas.length)];upd();q.focus();});
f.addEventListener('submit',async e=>{
  e.preventDefault();err.textContent='';
  if(!q.value.trim()){err.textContent='Écris quelque chose d\'abord 🙂';return;}
  send.disabled=true;send.textContent='Envoi…';
  try{
    const r=await fetch(location.pathname,{method:'POST',body:new FormData(f)});
    const j=await r.json().catch(()=>({}));
    if(!r.ok||!j.ok) throw new Error(j.err||'Échec de l\'envoi, réessaie.');
    document.getElementById('ask').style.display='none';document.getElementById('done').style.display='block';
    q.value='';upd();
  }catch(x){err.textContent=x.message;}
  send.disabled=false;send.textContent='Envoyer';
});
document.getElementById('again').addEventListener('click',()=>{document.getElementById('done').style.display='none';document.getElementById('ask').style.display='block';q.focus();});
}
}
</script>
</body>
</html>
