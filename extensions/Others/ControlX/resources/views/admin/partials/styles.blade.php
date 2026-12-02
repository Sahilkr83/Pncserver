<style>
.cx { --cx-card:#0e1521; --cx-border:#1b2638; --cx-text:#e6edf6; --cx-muted:#8a97a8; --cx-track:#060b13; --cx-soft:#0a111b; --cx-accent:#0f56a8; --cx-accent2:#1c74d9;
      --cx-ok:#22c55e; --cx-warn:#f59e0b; --cx-bad:#ef4444; --cx-shadow:0 1px 2px rgba(0,0,0,.35); }
.cx { color:var(--cx-text); display:flex; flex-direction:column; gap:1.25rem; }
.cx * { box-sizing:border-box; }
.cx-card { background:var(--cx-card); border:1px solid var(--cx-border); border-radius:1rem; padding:1.15rem; box-shadow:var(--cx-shadow); }
.cx-muted { color:var(--cx-muted); font-size:.8rem; }
.cx-title { font-weight:700; font-size:.95rem; margin-bottom:.6rem; display:flex; align-items:center; gap:.5rem; }

/* hero banner */
.cx-hero { border-radius:1rem; padding:1.25rem 1.5rem; color:#fff; background:linear-gradient(120deg,#0b3d7a 0%,#0f56a8 55%,#1c74d9 100%); display:flex; justify-content:space-between; align-items:center; gap:1rem; flex-wrap:wrap; box-shadow:0 8px 24px rgba(15,86,168,.3); }
.cx-hero h2 { font-size:1.25rem; font-weight:800; margin:0; letter-spacing:-.01em; }
.cx-hero p { margin:.15rem 0 0; opacity:.85; font-size:.85rem; }
.cx-hero-pills { display:flex; gap:.5rem; flex-wrap:wrap; }
.cx-pill { background:rgba(255,255,255,.18); border:1px solid rgba(255,255,255,.25); border-radius:999px; padding:.25rem .7rem; font-size:.75rem; font-weight:600; backdrop-filter:blur(4px); }

/* stat cards */
.cx-stats { display:grid; grid-template-columns:repeat(auto-fit,minmax(170px,1fr)); gap:.9rem; }
.cx-stat { display:flex; align-items:center; gap:.85rem; background:var(--cx-card); border:1px solid var(--cx-border); border-radius:1rem; padding:1rem 1.1rem; box-shadow:var(--cx-shadow); }
.cx-stat .ico { width:2.6rem; height:2.6rem; border-radius:.8rem; display:grid; place-items:center; flex:none; }
.cx-stat .ico svg { width:1.35rem; height:1.35rem; }
.cx-stat b { display:block; font-size:1.6rem; line-height:1.1; font-weight:800; }
.cx-stat span { color:var(--cx-muted); font-size:.78rem; }
.ico-total { background:#eef2ff; color:#4f46e5; } .ico-ok { background:#d1fae5; color:#059669; }
.ico-bad { background:#fee2e2; color:#dc2626; } .ico-wait { background:#fef3c7; color:#d97706; }
.dark .ico-total { background:#312e81; color:#c7d2fe; } .dark .ico-ok { background:#064e3b; color:#6ee7b7; }
.dark .ico-bad { background:#7f1d1d; color:#fecaca; } .dark .ico-wait { background:#78350f; color:#fde68a; }

/* vps cards */
.cx-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(380px,1fr)); gap:1.1rem; }
.cx-vps { position:relative; overflow:hidden; transition:transform .15s, box-shadow .15s; }
.cx-vps:hover { transform:translateY(-2px); box-shadow:0 10px 28px rgba(15,23,42,.12); }
.cx-vps::before { content:""; position:absolute; left:0; top:0; bottom:0; width:4px; background:var(--cx-track); }
.cx-vps.s-online::before { background:var(--cx-ok); } .cx-vps.s-offline::before { background:var(--cx-bad); }
.cx-vps.s-pending::before { background:var(--cx-warn); } .cx-vps.s-revoked::before { background:#94a3b8; }
.cx-vps.s-pending { border-style:dashed; }
.cx-head { display:flex; justify-content:space-between; align-items:flex-start; gap:.6rem; }
.cx-name { font-weight:800; font-size:1.05rem; color:inherit; text-decoration:none; letter-spacing:-.01em; }
.cx-name:hover { color:var(--cx-accent); }
.cx-badge { display:inline-flex; align-items:center; gap:.35rem; padding:.18rem .65rem; border-radius:999px; font-size:.72rem; font-weight:700; white-space:nowrap; }
.cx-badge::before { content:""; width:.45rem; height:.45rem; border-radius:50%; background:currentColor; }
.cx-online,.cx-success { background:#d1fae5; color:#047857; } .cx-offline,.cx-failed,.cx-timed_out { background:#fee2e2; color:#b91c1c; }
.cx-pending { background:#fef3c7; color:#b45309; } .cx-revoked { background:#e2e8f0; color:#475569; }
.cx-running,.cx-dispatched { background:#dbeafe; color:#1d4ed8; }
.cx-online::before { animation:cxpulse 1.8s infinite; }
@keyframes cxpulse { 0%{box-shadow:0 0 0 0 rgba(16,185,129,.55)} 70%{box-shadow:0 0 0 6px rgba(16,185,129,0)} 100%{box-shadow:0 0 0 0 rgba(16,185,129,0)} }
.dark .cx-online,.dark .cx-success { background:#064e3b; color:#6ee7b7; } .dark .cx-offline,.dark .cx-failed,.dark .cx-timed_out { background:#7f1d1d; color:#fecaca; }
.dark .cx-pending { background:#78350f; color:#fde68a; } .dark .cx-revoked { background:#3f3f46; color:#e4e4e7; }
.dark .cx-running,.dark .cx-dispatched { background:#1e3a8a; color:#bfdbfe; }

.cx-chips { display:flex; flex-wrap:wrap; gap:.4rem; margin:.7rem 0; }
.cx-chip { background:var(--cx-soft); border:1px solid var(--cx-border); border-radius:.5rem; padding:.15rem .55rem; font-size:.72rem; color:var(--cx-muted); }
.cx-chip b { color:var(--cx-text); font-weight:600; }

/* gauges */
.cx-gauges { display:grid; grid-template-columns:repeat(3,1fr); gap:.5rem; margin:.4rem 0 .8rem; }
.cx-gauge { text-align:center; }
.cx-gauge svg { width:5.2rem; height:5.2rem; transform:rotate(-90deg); }
.cx-gauge .bg { fill:none; stroke:var(--cx-track); stroke-width:3.4; }
.cx-gauge .fg { fill:none; stroke:var(--cx-ok); stroke-width:3.4; stroke-linecap:round; transition:stroke-dasharray .6s; }
.cx-gauge.mid .fg { stroke:var(--cx-warn); } .cx-gauge.hi .fg { stroke:var(--cx-bad); } .cx-gauge.na .fg { stroke:transparent; }
.cx-gauge .wrap { position:relative; width:5.2rem; height:5.2rem; margin:0 auto; }
.cx-gauge .val { position:absolute; inset:0; display:grid; place-items:center; font-weight:800; font-size:1rem; }
.cx-gauge .lbl { font-weight:700; font-size:.78rem; margin-top:.15rem; }
.cx-gauge .sub { color:var(--cx-muted); font-size:.68rem; }
.cx-gauge.stale { opacity:.45; }

.cx-net { display:grid; grid-template-columns:1fr 1fr; gap:.6rem; margin-bottom:.8rem; }
.cx-netbox { background:var(--cx-soft); border:1px solid var(--cx-border); border-radius:.75rem; padding:.55rem .75rem; }
.cx-netbox span { display:block; font-size:.68rem; text-transform:uppercase; letter-spacing:.04em; color:var(--cx-muted); }
.cx-netbox b { font-size:.95rem; }
.cx-netbox.in b { color:#059669; } .cx-netbox.out b { color:#d97706; }
.cx-net.stale { opacity:.45; }

.cx-foot { display:flex; flex-wrap:wrap; gap:.3rem 1rem; font-size:.74rem; color:var(--cx-muted); margin-bottom:.8rem; }
.cx-foot b { color:var(--cx-text); font-weight:600; }
.cx-actions { display:flex; flex-wrap:wrap; gap:.5rem 1rem; border-top:1px solid var(--cx-border); padding-top:.75rem; align-items:center; }
.cx-btn { display:inline-flex; align-items:center; gap:.35rem; padding:.4rem .9rem; border-radius:.6rem; border:1px solid var(--cx-border); background:var(--cx-card); color:inherit; font-size:.8rem; font-weight:600; cursor:pointer; text-decoration:none; }
.cx-btn:hover { border-color:var(--cx-accent); color:var(--cx-accent); }
.cx-btn.primary { background:linear-gradient(120deg,var(--cx-accent),var(--cx-accent2)); border-color:transparent; color:#fff; }
.cx-btn.primary:hover { color:#fff; filter:brightness(1.08); }
.cx-wait { background:var(--cx-soft); border:1px dashed var(--cx-border); border-radius:.75rem; padding:.9rem; font-size:.82rem; color:var(--cx-muted); margin:.8rem 0; }

/* install command card */
.cx-cmd { border:1px solid #c7d2fe; background:linear-gradient(180deg,rgba(99,102,241,.08),transparent); border-radius:1rem; padding:1.1rem; }
.dark .cx-cmd { border-color:#4338ca; }
.cx-cmd pre { white-space:pre-wrap; word-break:break-all; font-size:.78rem; margin:.7rem 0; padding:.8rem; border-radius:.7rem; background:#0f172a; color:#e2e8f0; user-select:all; }
.cx-cmd.done { border-color:#6ee7b7; background:linear-gradient(180deg,rgba(16,185,129,.1),transparent); }

/* steps (empty state) */
.cx-steps { display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:.9rem; margin-top:.8rem; }
.cx-step { background:var(--cx-soft); border:1px solid var(--cx-border); border-radius:.9rem; padding:.9rem; text-align:left; }
.cx-step i { font-style:normal; display:inline-grid; place-items:center; width:1.6rem; height:1.6rem; border-radius:50%; background:var(--cx-accent); color:#fff; font-weight:800; font-size:.8rem; margin-bottom:.4rem; }

/* detail page */
.cx-detail-top { display:grid; grid-template-columns:1.1fr 1fr; gap:1.1rem; }
.cx-info { display:grid; grid-template-columns:repeat(auto-fit,minmax(150px,1fr)); gap:.7rem 1rem; }
.cx-info div span { display:block; color:var(--cx-muted); font-size:.68rem; text-transform:uppercase; letter-spacing:.04em; }
.cx-info div { font-size:.88rem; font-weight:600; word-break:break-word; }
.cx-seg { display:inline-flex; background:var(--cx-soft); border:1px solid var(--cx-border); border-radius:.7rem; padding:.2rem; gap:.15rem; }
.cx-seg button { border:0; background:transparent; color:var(--cx-muted); font-size:.78rem; font-weight:700; padding:.35rem .8rem; border-radius:.5rem; cursor:pointer; }
.cx-seg button.on { background:linear-gradient(120deg,var(--cx-accent),var(--cx-accent2)); color:#fff; }
.cx-charts { display:grid; grid-template-columns:repeat(auto-fit,minmax(420px,1fr)); gap:1rem; }
.cx-chart-card { background:var(--cx-soft); border:1px solid var(--cx-border); border-radius:.9rem; padding:.9rem; }
.cx-chart-box { position:relative; height:220px; }
.cx-table { width:100%; border-collapse:collapse; font-size:.82rem; }
.cx-table th { text-align:left; color:var(--cx-muted); font-weight:600; font-size:.72rem; text-transform:uppercase; letter-spacing:.04em; padding:.4rem .6rem; border-bottom:1px solid var(--cx-border); }
.cx-table td { padding:.5rem .6rem; border-bottom:1px solid var(--cx-border); vertical-align:top; }
.cx-table tr:last-child td { border-bottom:0; }
.cx-scroll { overflow-x:auto; }
.cx-empty { text-align:center; padding:2.2rem 1.2rem; }
.cx-empty h3 { font-size:1.15rem; font-weight:800; margin:0 0 .3rem; }
@media (max-width:900px){ .cx-detail-top{grid-template-columns:1fr;} }
@media (max-width:520px){ .cx-charts{grid-template-columns:1fr;} .cx-grid{grid-template-columns:1fr;} .cx-gauge svg,.cx-gauge .wrap{width:4.4rem;height:4.4rem;} }

/* ---- dark badge / icon colours (always on) ---- */
.cx-online,.cx-success { background:#052e1a; color:#4ade80; } .cx-offline,.cx-failed,.cx-timed_out { background:#3b0d12; color:#f87171; }
.cx-pending { background:#3a2606; color:#fbbf24; } .cx-revoked { background:#232b38; color:#cbd5e1; }
.cx-running,.cx-dispatched { background:#0b2a52; color:#7db8f5; }
.ico-total { background:#0b2a52; color:#7db8f5; } .ico-ok { background:#052e1a; color:#4ade80; }
.ico-bad { background:#3b0d12; color:#f87171; } .ico-wait { background:#3a2606; color:#fbbf24; }
.cx-netbox.in b { color:#60a5fa; } .cx-netbox.out b { color:#fbbf24; }
.cx-cmd { border-color:#0f56a8; background:linear-gradient(180deg,rgba(15,86,168,.18),transparent); }
.cx-vps:hover { box-shadow:0 10px 28px rgba(0,0,0,.45); }
.cx-card,.cx-stat,.cx-btn,.cx-chip { transition:border-color .2s, background .2s, box-shadow .2s, transform .2s; }
.cx-gauge .fg { transition:stroke-dasharray .8s cubic-bezier(.22,.8,.3,1), stroke .4s; }

/* ---- detail page, panel style ---- */
.cx-top { display:flex; justify-content:space-between; align-items:center; gap:1rem; flex-wrap:wrap; }
.cx-ipbox { text-align:right; } .cx-ipbox span { display:block; color:var(--cx-muted); font-size:.68rem; text-transform:uppercase; letter-spacing:.05em; }
.cx-ipbox b { font-size:1.25rem; font-weight:800; letter-spacing:.01em; font-variant-numeric:tabular-nums; }
.cx-layout { display:grid; grid-template-columns:minmax(260px,.8fr) 2fr; gap:1rem; align-items:start; }
.cx-main { display:flex; flex-direction:column; gap:1rem; min-width:0; }
.cx-three { display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:1rem; }
.cx-rows { display:flex; flex-direction:column; }
.cx-row { display:flex; justify-content:space-between; align-items:center; gap:.8rem; padding:.7rem 0; border-bottom:1px solid var(--cx-border); font-size:.86rem; }
.cx-row:last-child { border-bottom:0; }
.cx-row > span { color:var(--cx-text); font-weight:600; }
.cx-row > em, .cx-row > b { font-style:normal; background:#1a2331; color:#cbd5e1; font-size:.7rem; font-weight:700; padding:.3rem .6rem; border-radius:.4rem; letter-spacing:.02em; text-align:right; word-break:break-word; font-variant-numeric:tabular-nums; }
.cx-res.stale { opacity:.5; }
.cx-res-head { display:flex; justify-content:space-between; align-items:baseline; margin-bottom:.7rem; }
.cx-res-head b:first-child { font-size:1.05rem; } .cx-res-head b:last-child { font-size:1.05rem; font-variant-numeric:tabular-nums; }
.cx-bar { height:.5rem; border-radius:999px; background:var(--cx-track); overflow:hidden; }
.cx-bar i { display:block; height:100%; min-width:.5rem; border-radius:999px; background:linear-gradient(90deg,var(--cx-accent),var(--cx-accent2)); transition:width .9s cubic-bezier(.22,.8,.3,1), background .4s; }
.cx-bar i.mid { background:linear-gradient(90deg,#b45309,var(--cx-warn)); } .cx-bar i.hi { background:linear-gradient(90deg,#b91c1c,var(--cx-bad)); }
.cx-res-sub { display:flex; justify-content:space-between; gap:.5rem; margin-top:.5rem; color:var(--cx-muted); font-size:.74rem; }
.cx-netwrap { display:grid; grid-template-columns:auto 1fr 1fr; gap:1.4rem; align-items:center; }
.cx-donut { width:7.6rem; height:7.6rem; position:relative; }
.cx-donut svg { width:100%; height:100%; transform:rotate(-90deg); }
.cx-donut circle { fill:none; stroke-width:5; transition:stroke-dasharray .9s cubic-bezier(.22,.8,.3,1), stroke-dashoffset .9s cubic-bezier(.22,.8,.3,1); }
.cx-donut .val { position:absolute; inset:0; display:grid; place-items:center; text-align:center; font-weight:800; font-size:.85rem; line-height:1.15; }
.cx-legend { display:flex; flex-direction:column; gap:.65rem; }
.cx-legend div { display:flex; justify-content:space-between; align-items:center; gap:.6rem; font-size:.84rem; font-weight:600; }
.cx-legend div::before { content:""; width:.55rem; height:.55rem; border-radius:50%; background:var(--dot,#64748b); flex:none; margin-right:-.15rem; }
.cx-legend div span { flex:1; } .cx-legend div b { background:#1a2331; font-size:.7rem; padding:.28rem .55rem; border-radius:.4rem; font-variant-numeric:tabular-nums; }
.cx-chart-card { background:var(--cx-soft); }
@media (max-width:1000px){ .cx-layout{grid-template-columns:1fr;} .cx-netwrap{grid-template-columns:1fr;justify-items:center;} .cx-legend{width:100%;} }

.cx-banner { display:flex; align-items:center; gap:.6rem; flex-wrap:wrap; margin-top:.7rem; }
.cx-tag { display:inline-flex; align-items:center; gap:.45rem; background:#1a2331; color:#cbd5e1; border-radius:.5rem; padding:.32rem .7rem; font-size:.74rem; font-weight:700; letter-spacing:.02em; }
.cx-tag small { color:#8a97a8; font-weight:600; text-transform:uppercase; font-size:.62rem; letter-spacing:.06em; }
.cx-tag.loc { background:linear-gradient(120deg,#0b2a52,#0f4a8f); color:#e6f0fb; }
.cx-tag .flag { font-size:1.05rem; line-height:1; }
</style>
