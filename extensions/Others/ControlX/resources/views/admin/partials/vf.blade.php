<style>
/* VirtFusion-style panel look for the admin dashboard */
.vf { --vf-bg:#0b121c; --vf-line:#131c2a; --vf-chip:#141c28; --vf-chip2:#1a2331; --vf-text:#e6edf6; --vf-soft:#cbd5e1; --vf-mute:#9aa7b8; --vf-blue:#0f56a8; --vf-blue2:#1c74d9;
      color:var(--vf-text); display:flex; flex-direction:column; gap:1.4rem; }
.vf * { box-sizing:border-box; }
.vf a { color:inherit; text-decoration:none; }
.vf-top { display:flex; justify-content:space-between; align-items:flex-start; gap:1rem; flex-wrap:wrap; }
.vf-top h1 { margin:0; font-size:1.9rem; font-weight:300; letter-spacing:-.01em; }
.vf-top h1 b { font-weight:800; }
.vf-top .sub { margin-top:.2rem; font-size:.95rem; color:var(--vf-soft); }
.vf-cards { display:grid; grid-template-columns:repeat(auto-fit,minmax(300px,1fr)); gap:1.1rem; }
.vf-card { background:var(--vf-bg); border:1px solid var(--vf-line); border-radius:.9rem; padding:1.3rem 1.4rem; min-height:12.5rem; }
.vf-card h2 { margin:0 0 1rem; font-size:1.15rem; font-weight:800; display:flex; justify-content:space-between; align-items:center; gap:.6rem; }
.vf-card h2 span { font-size:.85rem; font-weight:700; background:#0b3b46; color:#5eead4; border-radius:.4rem; padding:.3rem .6rem; }
.vf-card h2 span.mail { background:none; color:#3b82f6; font-weight:500; padding:0; font-size:.82rem; }
.vf-kv { display:flex; justify-content:space-between; align-items:center; gap:.8rem; padding:.45rem 0; font-size:.85rem; }
.vf-kv em { font-style:normal; background:var(--vf-chip2); color:var(--vf-soft); font-size:.68rem; font-weight:800; padding:.38rem .7rem; border-radius:.4rem; letter-spacing:.03em; text-transform:uppercase; max-width:60%; word-break:break-all; text-align:right; }
.vf-notif-empty { text-align:center; color:var(--vf-soft); font-size:.85rem; padding-top:.6rem; }
.vf-notif-empty svg { width:3.4rem; height:3.4rem; color:#145a68; display:block; margin:0 auto .7rem; }
.vf-notif-item { font-size:.82rem; padding:.45rem 0; border-bottom:1px solid var(--vf-line); color:#fca5a5; }
.vf-traffic { display:grid; grid-template-columns:auto 1fr 1fr 1fr; gap:.55rem .5rem; align-items:center; font-size:.62rem; color:var(--vf-soft); text-align:center; font-weight:700; letter-spacing:.04em; }
.vf-traffic .pill { border-radius:.35rem; padding:.55rem .4rem; font-size:.74rem; font-weight:800; }
.vf-traffic .in { background:#0c2d57; color:#3b9cff; } .vf-traffic .out { background:#3b2410; color:#fb923c; } .vf-traffic .tot { background:#161d29; color:#fff; }
.vf-muted { color:var(--vf-mute); font-size:.78rem; }
.vf-sec { display:flex; justify-content:space-between; align-items:center; gap:1rem; }
.vf-sec h3 { margin:0; font-size:1rem; font-weight:800; }

/* server list */
.vf-head { display:grid; grid-template-columns:1fr 9rem 11rem 8.5rem; gap:1rem; padding:0 1.6rem; font-size:.62rem; font-weight:800; letter-spacing:.06em; color:var(--vf-mute); text-transform:uppercase; margin-bottom:.7rem; }
.vf-list { background:var(--vf-bg); border:1px solid var(--vf-line); border-radius:.9rem; overflow:hidden; }
.vf-srv { display:grid; grid-template-columns:1fr 9rem 11rem 8.5rem; gap:1rem; align-items:center; padding:1.5rem 1.6rem 1.1rem; border-bottom:1px solid #111a27; }
.vf-srv:last-child { border-bottom:0; }
.vf-name { font-size:1.2rem; font-weight:800; }
.vf-name:hover { color:#60a5fa; }
.vf-host { color:var(--vf-mute); font-size:.76rem; margin-top:.15rem; }
.vf-status span { display:inline-block; font-size:.66rem; font-weight:800; letter-spacing:.05em; text-transform:uppercase; padding:.55rem 1.6rem; border-radius:.35rem; }
.vf-st-online { background:#062a2d; color:#14b8a6; } .vf-st-offline { background:#3b0d12; color:#f87171; }
.vf-st-pending { background:#3a2606; color:#fbbf24; } .vf-st-revoked { background:#232b38; color:#cbd5e1; }
.vf-created { font-size:.88rem; font-weight:500; }
.vf-btn { display:inline-flex; align-items:center; justify-content:center; width:100%; background:var(--vf-blue); color:#fff !important; font-weight:800; font-size:.88rem; padding:.85rem 1.2rem; border-radius:.5rem; border:1px solid var(--vf-blue2); }
.vf-btn:hover { background:#1263c0; }
.vf-chips { grid-column:1 / 4; display:flex; flex-wrap:wrap; gap:.55rem; margin-top:.2rem; }
.vf-chips span { background:var(--vf-chip); color:var(--vf-soft); font-size:.64rem; font-weight:700; letter-spacing:.03em; text-transform:uppercase; padding:.5rem .75rem; border-radius:.3rem; }
.vf-chips span.arch { border:1px solid #c2610c; color:#fb923c; background:#1a1410; }
.vf-ip { display:flex; justify-content:flex-end; align-items:center; gap:.7rem; }
.vf-ip span { background:var(--vf-chip); color:var(--vf-soft); font-size:.7rem; font-weight:700; padding:.5rem .75rem; border-radius:.3rem; }

.vf-access { grid-column:1 / -1; display:flex; flex-wrap:wrap; align-items:center; gap:.5rem; }
.vf-access .lbl { font-size:.62rem; font-weight:800; letter-spacing:.06em; text-transform:uppercase; color:var(--vf-mute); margin-right:.2rem; }
.vf-user { display:inline-flex; align-items:center; gap:.5rem; background:var(--vf-chip); color:var(--vf-soft); font-size:.74rem; font-weight:700; padding:.3rem .35rem .3rem .7rem; border-radius:.35rem; }
.vf-user small { color:var(--vf-mute); font-weight:500; margin-left:.25rem; }
.vf-user button { border:0; background:#3b0d12; color:#f87171; width:1.4rem; height:1.4rem; border-radius:.25rem; cursor:pointer; font-size:1rem; line-height:1; }
.vf-user button:hover { background:#7f1d1d; color:#fff; }

/* live usage strip */
.vf-usage { grid-column:1 / -1; display:grid; grid-template-columns:repeat(5,1fr); gap:1.1rem; margin-top:.3rem; }
.vf-usage.stale { opacity:.5; }
.vf-meter .top { display:flex; justify-content:space-between; font-size:.7rem; font-weight:800; letter-spacing:.04em; text-transform:uppercase; color:var(--vf-soft); margin-bottom:.35rem; }
.vf-meter .bar { height:.4rem; border-radius:999px; background:#060b13; overflow:hidden; }
.vf-meter .bar i { display:block; height:100%; min-width:.4rem; border-radius:999px; background:linear-gradient(90deg,var(--vf-blue),var(--vf-blue2)); transition:width .9s cubic-bezier(.22,.8,.3,1), background .4s; }
.vf-meter .bar i.mid { background:linear-gradient(90deg,#b45309,#f59e0b); } .vf-meter .bar i.hi { background:linear-gradient(90deg,#b91c1c,#ef4444); }
.vf-meter .sub { color:var(--vf-mute); font-size:.68rem; margin-top:.3rem; }
.vf-net b { display:block; font-size:.95rem; margin-top:.05rem; font-variant-numeric:tabular-nums; }
.vf-net.in b { color:#60a5fa; } .vf-net.out b { color:#fbbf24; }
.vf-net .top { font-size:.7rem; font-weight:800; letter-spacing:.04em; text-transform:uppercase; color:var(--vf-soft); }
.vf-foot { grid-column:1 / -1; display:flex; flex-wrap:wrap; gap:.3rem 1.2rem; font-size:.74rem; color:var(--vf-mute); }
.vf-foot b { color:var(--vf-text); font-weight:600; }
.vf-note { grid-column:1 / -1; background:#0a111b; border:1px dashed #1b2638; border-radius:.7rem; padding:.85rem 1rem; font-size:.82rem; color:var(--vf-mute); }
.vf-actions { grid-column:1 / -1; display:flex; flex-wrap:wrap; gap:.5rem 1.2rem; align-items:center; border-top:1px solid #111a27; padding-top:.8rem; }
.vf-empty { padding:3rem 1.4rem; text-align:center; color:var(--vf-mute); }
.vf-empty h3 { color:var(--vf-text); margin:0 0 .4rem; font-size:1.1rem; font-weight:800; }
.vf-steps { display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:.9rem; margin-top:1.2rem; text-align:left; }
.vf-step { background:#0a111b; border:1px solid var(--vf-line); border-radius:.7rem; padding:.9rem; font-size:.82rem; }
.vf-step i { font-style:normal; display:inline-grid; place-items:center; width:1.6rem; height:1.6rem; border-radius:50%; background:var(--vf-blue); color:#fff; font-weight:800; font-size:.8rem; margin-bottom:.4rem; }
.vf-step b { display:block; color:var(--vf-text); }
.vf-table { width:100%; border-collapse:collapse; font-size:.82rem; }
.vf-table th { text-align:left; color:var(--vf-mute); font-weight:800; font-size:.62rem; text-transform:uppercase; letter-spacing:.06em; padding:.4rem .6rem; border-bottom:1px solid var(--vf-line); }
.vf-table td { padding:.6rem; border-bottom:1px solid #111a27; }
.vf-table tr:last-child td { border-bottom:0; }
@media (max-width:860px){ .vf-head{display:none;} .vf-srv{grid-template-columns:1fr 1fr;} .vf-chips{grid-column:1 / 3;} .vf-ip{justify-content:flex-start; grid-column:1 / 3;} .vf-usage{grid-template-columns:repeat(2,1fr);} }
</style>
