<style>
.kyc{--k-ac:#2f6bff;--k-st:var(--k-ac);--k-line:rgba(128,128,128,.25);--k-soft:rgba(128,128,128,.07);--k-r:14px;max-width:1120px;margin:0 auto;padding:6px 0 48px;color:inherit}
.kyc *{box-sizing:border-box}
.kyc h1,.kyc h2,.kyc h3,.kyc p,.kyc dl,.kyc dd,.kyc ul{margin:0;padding:0}
.kyc svg{flex:none}
.kyc-muted{opacity:.68;font-size:.86rem}
.kyc-ico{display:inline-grid;place-items:center}

/* page header */
.kyc-top{display:flex;justify-content:space-between;align-items:flex-end;gap:16px;flex-wrap:wrap;margin-bottom:22px}
.kyc-eyebrow{font-size:.72rem;letter-spacing:.1em;text-transform:uppercase;opacity:.6;font-weight:700}
.kyc-top h1{font-size:1.65rem;font-weight:800;line-height:1.2;margin-top:4px}
.kyc-top .sub{opacity:.72;margin-top:4px;max-width:620px;font-size:.93rem}
.kyc-pill{display:inline-flex;align-items:center;gap:8px;padding:7px 14px;border-radius:999px;font-size:.8rem;font-weight:700;border:1px solid color-mix(in srgb,var(--k-st) 40%,transparent);background:color-mix(in srgb,var(--k-st) 14%,transparent);color:var(--k-st)}
.kyc-pill i{width:8px;height:8px;border-radius:50%;background:var(--k-st);display:block}
.st-unverified{--k-st:#64748b}.st-pending{--k-st:#f59e0b}.st-approved,.st-waived{--k-st:#22c55e}.st-rejected{--k-st:#ef4444}

/* two column layout */
.kyc-layout{display:grid;grid-template-columns:minmax(0,1fr) 330px;gap:22px;align-items:start}
.kyc-main,.kyc-side{display:flex;flex-direction:column;gap:18px;min-width:0}
@media (max-width:960px){.kyc-layout{grid-template-columns:1fr}}

/* cards */
.kyc-card{border:1px solid var(--k-line);background:var(--k-soft);border-radius:var(--k-r);overflow:hidden}
.kyc-card-h{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:14px 18px;border-bottom:1px solid var(--k-line);font-weight:700;font-size:.95rem}
.kyc-card-h small{font-weight:500;opacity:.65;font-size:.8rem}
.kyc-card-b{padding:18px}

/* status card */
.kyc-status{display:flex;gap:16px;align-items:flex-start;padding:22px;border-bottom:1px solid var(--k-line);background:linear-gradient(135deg,color-mix(in srgb,var(--k-st) 13%,transparent),transparent 65%)}
.kyc-status .ic{width:54px;height:54px;border-radius:14px;display:grid;place-items:center;color:var(--k-st);background:color-mix(in srgb,var(--k-st) 16%,transparent);border:1px solid color-mix(in srgb,var(--k-st) 38%,transparent)}
.kyc-status h2{font-size:1.2rem;font-weight:800}
.kyc-status p{opacity:.78;margin-top:4px;font-size:.92rem;line-height:1.5}

/* stepper */
.kyc-steps{list-style:none;display:flex;margin:0;padding:20px 18px 22px}
.kyc-steps li{flex:1;display:flex;flex-direction:column;align-items:center;gap:8px;text-align:center;position:relative;font-size:.8rem;font-weight:600;opacity:.5}
.kyc-steps li:not(:first-child)::before{content:"";position:absolute;top:15px;right:50%;width:100%;height:2px;background:var(--k-line)}
.kyc-steps .dot{width:32px;height:32px;border-radius:50%;display:grid;place-items:center;font-weight:800;font-size:.82rem;background:var(--k-soft);border:2px solid var(--k-line);position:relative;z-index:1}
.kyc-steps li.done,.kyc-steps li.cur,.kyc-steps li.bad{opacity:1}
.kyc-steps li.done::before,.kyc-steps li.cur::before,.kyc-steps li.bad::before{background:#22c55e}
.kyc-steps li.done .dot{background:#22c55e;border-color:#22c55e;color:#fff}
.kyc-steps li.cur .dot{background:var(--k-ac);border-color:var(--k-ac);color:#fff;box-shadow:0 0 0 4px color-mix(in srgb,var(--k-ac) 24%,transparent)}
.kyc-steps li.bad .dot{background:#ef4444;border-color:#ef4444;color:#fff;box-shadow:0 0 0 4px rgba(239,68,68,.24)}

/* alerts */
.kyc-alert{display:flex;gap:12px;align-items:flex-start;padding:13px 16px;border-radius:12px;font-size:.9rem;line-height:1.45;border:1px solid var(--k-line);background:var(--k-soft);border-left:4px solid var(--k-ac)}
.kyc-alert.bad{border-left-color:#ef4444;background:rgba(239,68,68,.08)}
.kyc-alert.warn{border-left-color:#f59e0b;background:rgba(245,158,11,.08)}
.kyc-alert svg{margin-top:1px}
.kyc-alert.bad svg{color:#ef4444}.kyc-alert.warn svg{color:#f59e0b}

/* wizard */
.kyc-wz{display:flex;flex-direction:column}
.kyc-sec{padding:20px 18px;border-top:1px solid var(--k-line)}
.kyc-sec:first-child{border-top:0}
.kyc-sec-h{display:flex;align-items:center;gap:10px;font-weight:700;margin-bottom:14px}
.kyc-sec-h .n{width:24px;height:24px;border-radius:50%;display:grid;place-items:center;background:var(--k-ac);color:#fff;font-size:.76rem}
.kyc-sec-h small{font-weight:500;opacity:.62;font-size:.8rem;margin-left:auto}

.kyc-kinds{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px}
.kyc-kind{position:relative;text-align:left;cursor:pointer;border:1.5px solid var(--k-line);background:transparent;color:inherit;border-radius:12px;padding:13px 14px;display:flex;gap:12px;align-items:center;transition:.15s}
.kyc-kind:hover{border-color:color-mix(in srgb,var(--k-ac) 55%,transparent)}
.kyc-kind.on{border-color:var(--k-ac);background:color-mix(in srgb,var(--k-ac) 10%,transparent)}
.kyc-kind .e{width:40px;height:40px;border-radius:10px;display:grid;place-items:center;background:var(--k-soft);border:1px solid var(--k-line)}
.kyc-kind.on .e{background:var(--k-ac);border-color:var(--k-ac);color:#fff}
.kyc-kind b{display:block;font-size:.92rem}
.kyc-kind .s{font-size:.76rem;opacity:.68}
.kyc-kind .rd{position:absolute;top:11px;right:11px;width:16px;height:16px;border-radius:50%;border:2px solid var(--k-line)}
.kyc-kind.on .rd{border-color:var(--k-ac);background:radial-gradient(var(--k-ac) 45%,transparent 50%)}

.kyc-grid2{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px}
.kyc label.f{display:block;font-size:.82rem;font-weight:600}
.kyc-input{width:100%;margin-top:6px;padding:11px 13px;border-radius:10px;border:1px solid var(--k-line);background:transparent;color:inherit;font-size:.93rem}
.kyc-input:focus{outline:2px solid var(--k-ac);outline-offset:1px}

.kyc-drop{position:relative;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;text-align:center;min-height:180px;border:1.5px dashed var(--k-line);border-radius:12px;cursor:pointer;overflow:hidden;padding:14px;transition:.15s}
.kyc-drop:hover{border-color:var(--k-ac);background:color-mix(in srgb,var(--k-ac) 6%,transparent)}
.kyc-drop .ic{width:42px;height:42px;border-radius:50%;display:grid;place-items:center;background:color-mix(in srgb,var(--k-ac) 14%,transparent);color:var(--k-ac)}
.kyc-drop b{font-size:.9rem}
.kyc-drop.has{padding:0;border-style:solid;border-color:#22c55e}
.kyc-drop img{width:100%;height:100%;max-height:250px;object-fit:cover;display:block}
.kyc-drop .tag{position:absolute;left:10px;top:10px;background:rgba(0,0,0,.68);color:#fff;border-radius:999px;font-size:.72rem;padding:3px 10px;font-weight:600}
.kyc-drop .load{position:absolute;inset:0;display:none;place-items:center;background:rgba(0,0,0,.55);color:#fff;font-weight:600}
.kyc-drop .load.on{display:grid}
.kyc-note{display:flex;gap:8px;align-items:flex-start;font-size:.8rem;opacity:.72;margin-top:12px;line-height:1.5}
.kyc-err{color:#ef4444;font-size:.8rem;margin-top:6px}
.kyc-check{display:flex;gap:10px;align-items:flex-start;font-size:.86rem;cursor:pointer;line-height:1.45}
.kyc-check input{margin-top:3px;width:16px;height:16px;accent-color:var(--k-ac)}
.kyc-foot{display:flex;gap:14px;align-items:center;justify-content:space-between;flex-wrap:wrap;padding:16px 18px;border-top:1px solid var(--k-line);background:rgba(128,128,128,.05)}

.kyc-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;background:var(--k-ac);color:#fff;border:0;border-radius:10px;padding:11px 22px;font-weight:700;cursor:pointer;text-decoration:none;font-size:.92rem}
.kyc-btn:hover{filter:brightness(1.08)}
.kyc-btn.ghost{background:transparent;color:inherit;border:1px solid var(--k-line)}
.kyc-btn.sm{padding:6px 12px;font-size:.78rem;border-radius:8px}
.kyc-btn[disabled]{opacity:.6;cursor:wait}

/* gallery */
.kyc-gallery{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:12px}
.kyc-doc{border:1px solid var(--k-line);border-radius:12px;overflow:hidden;background:var(--k-soft)}
.kyc-doc .pic{display:grid;place-items:center;aspect-ratio:16/10;background:rgba(128,128,128,.12);overflow:hidden}
.kyc-doc img{width:100%;height:100%;object-fit:cover;display:block}
.kyc-doc .cap{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:9px 12px;font-size:.82rem;font-weight:600}

/* sidebar */
.kyc-dl{display:flex;flex-direction:column}
.kyc-dl div{display:flex;justify-content:space-between;gap:12px;padding:11px 18px;border-top:1px solid var(--k-line);font-size:.88rem}
.kyc-dl div:first-child{border-top:0}
.kyc-dl dt{opacity:.65}
.kyc-dl dd{font-weight:600;text-align:right;word-break:break-word}
.kyc-dl dd.late{color:#ef4444}
.kyc-acc{list-style:none}
.kyc-acc li{display:flex;gap:10px;align-items:center;padding:10px 18px;border-top:1px solid var(--k-line);font-size:.88rem}
.kyc-acc li:first-child{border-top:0}
.kyc-acc li span.t{margin-left:auto;font-size:.74rem;opacity:.6}
.kyc-tl{list-style:none;padding:16px 18px 2px}
.kyc-tl li{position:relative;padding:0 0 16px 22px;font-size:.86rem}
.kyc-tl li::before{content:"";position:absolute;left:0;top:5px;width:10px;height:10px;border-radius:50%;background:var(--k-ac)}
.kyc-tl li::after{content:"";position:absolute;left:4.5px;top:17px;bottom:-3px;width:1px;background:var(--k-line)}
.kyc-tl li:last-child::after{display:none}
.kyc-tl li.ok::before{background:#22c55e}.kyc-tl li.no::before{background:#ef4444}
.kyc-tl small{display:block;opacity:.58;margin-top:2px;font-size:.76rem}
.kyc-sec-card{display:flex;gap:12px;align-items:flex-start;padding:16px 18px;font-size:.82rem;line-height:1.55;opacity:.8}
.kyc-sec-card b{display:block;font-size:.88rem;margin-bottom:2px;opacity:1}

/* compact widget (dashboard) */
.kyc-w{display:flex;gap:14px;align-items:center;justify-content:space-between;flex-wrap:wrap;padding:15px 18px;border-radius:12px;border:1px solid var(--k-line);border-left:4px solid var(--k-st);background:linear-gradient(90deg,color-mix(in srgb,var(--k-st) 11%,transparent),transparent)}
.kyc-w b{font-size:.98rem}
.kyc-badge{display:inline-flex;align-items:center;padding:3px 11px;border-radius:999px;font-size:.74rem;font-weight:700;background:rgba(128,128,128,.22)}
.kyc-badge.approved,.kyc-badge.waived{background:rgba(34,197,94,.22);color:#16a34a}
.kyc-badge.pending{background:rgba(245,158,11,.24);color:#d97706}
.kyc-badge.rejected{background:rgba(239,68,68,.22);color:#dc2626}
.kyc-warn{border-left:4px solid var(--k-ac)}

[x-cloak]{display:none!important}
.kyc-selfie{position:relative;display:flex;flex-direction:column;align-items:center;gap:12px;border:1.5px dashed var(--k-line);border-radius:12px;padding:16px;text-align:center}
.kyc-selfie.has{padding:0;border-style:solid;border-color:#22c55e;overflow:hidden;max-width:320px;margin:0 auto}
.kyc-selfie.has img{width:100%;display:block;transform:scaleX(-1)}
.kyc-selfie .tag{position:absolute;left:10px;top:10px;background:rgba(0,0,0,.68);color:#fff;border-radius:999px;font-size:.72rem;padding:3px 10px;font-weight:600}
.kyc-selfie-idle{display:flex;flex-direction:column;align-items:center;gap:6px}
.kyc-selfie-idle .ic{width:46px;height:46px;border-radius:50%;display:grid;place-items:center;background:color-mix(in srgb,var(--k-ac) 14%,transparent);color:var(--k-ac)}
.kyc-selfie-act{display:flex;gap:10px;justify-content:center;flex-wrap:wrap;margin-top:10px}
.kyc-selfie .kyc-selfie-act{margin-top:0}
.kyc-cam{position:relative;width:100%;max-width:340px;aspect-ratio:3/4;border-radius:14px;overflow:hidden;background:#000}
.kyc-cam video{width:100%;height:100%;object-fit:cover;transform:scaleX(-1);display:block}
.kyc-cam-ring{position:absolute;inset:12% 18%;border:3px dashed rgba(255,255,255,.75);border-radius:50%;pointer-events:none}
.kyc-selfie-load{font-weight:600;font-size:.88rem}
@media (max-width:640px){.kyc-top h1{font-size:1.35rem}.kyc-steps li{font-size:.7rem}.kyc-status{flex-direction:column}}
</style>
