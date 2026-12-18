<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?> · tax-bridge</title>
<style>
:root { --ink:#1d2430; --muted:#5d6878; --line:#dde2ea; --bg:#f6f7f9; --card:#fff; --accent:#0b6b5c; --err:#b42318; --warn:#9a6700; --ok:#1a7f37; }
* { box-sizing: border-box; }
body { margin:0; font:15px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; color:var(--ink); background:var(--bg); }
header { background:var(--ink); color:#fff; padding:10px 24px; display:flex; gap:20px; align-items:center; flex-wrap:wrap; }
header a { color:#dfe7f1; text-decoration:none; } header a:hover { color:#fff; }
header .brand { font-weight:700; color:#fff; margin-right:12px; }
main { max-width:1180px; margin:0 auto; padding:20px 24px 60px; }
h1 { font-size:22px; margin:6px 0 16px; } h2 { font-size:17px; margin:24px 0 10px; } h3 { font-size:15px; margin:16px 0 6px; }
.card { background:var(--card); border:1px solid var(--line); border-radius:8px; padding:16px 18px; margin-bottom:16px; }
table { border-collapse:collapse; width:100%; background:var(--card); }
th, td { text-align:left; padding:7px 9px; border-bottom:1px solid var(--line); vertical-align:top; }
th { font-size:13px; color:var(--muted); font-weight:600; background:#fafbfc; }
td.num, th.num { text-align:right; font-variant-numeric:tabular-nums; }
a { color:var(--accent); }
.muted { color:var(--muted); } .small { font-size:13px; }
.badge { display:inline-block; padding:1px 8px; border-radius:10px; font-size:12px; font-weight:600; background:#eef1f5; color:var(--muted); white-space:nowrap; }
.st-ready, .st-reported, .st-delivered, .st-accepted { background:#dafbe1; color:var(--ok); }
.st-needs_fixes, .st-rejected { background:#ffebe9; color:var(--err); }
.st-blocked { background:#fff8c5; color:var(--warn); }
.st-sent { background:#ddf4ff; color:#0969da; }
.sev-error, .sev-blocked { color:var(--err); font-weight:600; } .sev-warning { color:var(--warn); font-weight:600; }
.flash { padding:10px 14px; border-radius:6px; margin-bottom:14px; } .flash.ok { background:#dafbe1; } .flash.error { background:#ffebe9; }
button, .btn { font:inherit; padding:7px 14px; border-radius:6px; border:1px solid var(--accent); background:var(--accent); color:#fff; cursor:pointer; text-decoration:none; display:inline-block; }
button.secondary, .btn.secondary { background:#fff; color:var(--accent); }
input[type=text], input[type=date], input:not([type]), select, textarea { font:inherit; padding:5px 7px; border:1px solid #c5ccd6; border-radius:5px; width:100%; background:#fff; }
label { display:block; font-size:13px; color:var(--muted); margin-bottom:2px; }
.grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(210px,1fr)); gap:10px 14px; }
.row { display:flex; gap:10px; flex-wrap:wrap; align-items:center; }
.ar { direction:rtl; text-align:right; font-family:"Noto Naskh Arabic","Segoe UI",Tahoma,sans-serif; }
pre.xml { background:#0f1720; color:#d8e1ec; padding:12px; border-radius:6px; overflow:auto; max-height:420px; font-size:12px; }
.field-err input, .field-err select { border-color:var(--err); background:#fff6f5; }
.check-ok::before { content:"✓ "; color:var(--ok); font-weight:700; } .check-no::before { content:"○ "; color:var(--warn); font-weight:700; }
details summary { cursor:pointer; color:var(--accent); }
</style>
</head>
<body>
<header>
  <a class="brand" href="/">tax-bridge</a>
  <a href="/">Uploads</a><a href="/buyers">Buyers</a><a href="/company">Company</a><a href="/readiness">Readiness</a><a href="/rules">Rules</a><a href="/audit">Activity</a>
  <span class="small" style="margin-left:auto;color:#aab6c5">Prototype · mock provider, nothing is sent to the FTA</span>
</header>
<main>
<?php foreach ($flash as [$type, $msg]): ?><div class="flash <?= h($type) ?>"><?= h($msg) ?></div><?php endforeach; ?>
<?= $content ?>
</main>
</body>
</html>
