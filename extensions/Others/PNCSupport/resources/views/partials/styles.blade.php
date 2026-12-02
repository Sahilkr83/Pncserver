@php
    $pncsAccent = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($a = \Paymenter\Extensions\Others\PNCSupport\Services\Settings::get('accent_color', '#0066FF'))) ? $a : '#0066FF';
@endphp
<style>
.pncs{--p:{{ $pncsAccent }};--soft:#EAF2FF;--bg:#F8FAFC;--card:#FFFFFF;--tx:#111827;--mu:#64748B;--bd:#E2E8F0;--ok:#16A34A;--wa:#F59E0B;--er:#EF4444;--me:#EAF2FF;color:var(--tx);font-size:14px;line-height:1.5}
.dark .pncs{--soft:rgba(0,102,255,.16);--bg:#0B1220;--card:#111B2B;--tx:#F1F5F9;--mu:#94A3B8;--bd:#243247;--me:rgba(0,102,255,.18)}
.pncs *{box-sizing:border-box}
.pncs a{color:inherit;text-decoration:none}
.pncs-head{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-start;justify-content:space-between;margin-bottom:16px}
.pncs-h1{font-size:22px;font-weight:650;margin:0}
.pncs-h2{font-size:15px;font-weight:600;margin:0 0 10px}
.pncs-mu{color:var(--mu)}
.pncs-card{background:var(--card);border:1px solid var(--bd);border-radius:12px;padding:16px}
.pncs-card.flush{padding:0;overflow:hidden}
.pncs-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:40px;padding:0 16px;border-radius:8px;border:1px solid var(--bd);background:var(--card);color:var(--tx);font-weight:550;font-size:14px;cursor:pointer}
.pncs-btn:hover{border-color:var(--p)}
.pncs-btn[disabled]{opacity:.6;cursor:not-allowed}
.pncs-btn-primary{background:var(--p);border-color:var(--p);color:#fff}
.pncs-btn-primary:hover{filter:brightness(1.08)}
.pncs-btn-danger{color:var(--er)}
.pncs-btn-sm{min-height:32px;padding:0 10px;font-size:13px}
.pncs-stats{display:grid;grid-template-columns:repeat(2,1fr);gap:10px;margin-bottom:16px}
@media(min-width:768px){.pncs-stats{grid-template-columns:repeat(5,1fr)}}
.pncs-stat{background:var(--card);border:1px solid var(--bd);border-radius:12px;padding:12px 14px}
.pncs-stat b{display:block;font-size:22px;font-weight:650}
.pncs-stat span{font-size:12px;color:var(--mu)}
.pncs-filters{display:grid;gap:8px;padding:12px;border-bottom:1px solid var(--bd)}
@media(min-width:768px){.pncs-filters{grid-template-columns:1fr 200px 200px}}
.pncs-in{width:100%;min-height:40px;padding:8px 12px;border-radius:8px;border:1px solid var(--bd);background:var(--bg);color:var(--tx);font-size:14px}
.pncs-in:focus{outline:2px solid var(--p);outline-offset:-1px;border-color:var(--p)}
textarea.pncs-in{min-height:140px;resize:vertical;font-family:inherit}
.pncs-label{display:block;font-weight:550;margin-bottom:4px}
.pncs-err{color:var(--er);font-size:12px;margin-top:4px}
.pncs-row{display:grid;gap:6px;padding:12px 16px;border-bottom:1px solid var(--bd);align-items:center}
.pncs-row:last-child{border-bottom:0}
.pncs-row:hover{background:var(--soft)}
@media(min-width:900px){.pncs-row{grid-template-columns:minmax(0,1fr) 150px 100px 130px 150px}}
.pncs-subj{font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.pncs-id{color:var(--mu);font-weight:500;margin-right:6px}
.pncs-dot{display:inline-block;width:8px;height:8px;border-radius:50%;background:var(--p);margin-right:6px;vertical-align:middle}
.pncs-small{font-size:12px;color:var(--mu)}
.pncs-badge{display:inline-flex;align-items:center;padding:2px 10px;border-radius:999px;font-size:12px;font-weight:600;border:1px solid transparent;white-space:nowrap}
.pncs-b-gray{background:rgba(100,116,139,.14);color:var(--mu)}
.pncs-b-blue{background:var(--soft);color:var(--p)}
.pncs-b-green{background:rgba(22,163,74,.14);color:var(--ok)}
.pncs-b-amber{background:rgba(245,158,11,.16);color:#B45309}
.dark .pncs-b-amber{color:var(--wa)}
.pncs-b-red{background:rgba(239,68,68,.14);color:var(--er)}
.pncs-grid{display:grid;gap:16px}
@media(min-width:1024px){.pncs-grid{grid-template-columns:minmax(0,1fr) 300px}}
.pncs-two{display:grid;gap:14px}
@media(min-width:768px){.pncs-two{grid-template-columns:1fr 1fr}}
.pncs-hide-m{}
@media(max-width:1023px){.pncs-hide-m{display:none}}
@media(min-width:1024px){.pncs-only-m{display:none!important}}
.pncs-msgs{display:flex;flex-direction:column;gap:12px}
.pncs-msg{max-width:92%;border:1px solid var(--bd);border-radius:12px;padding:10px 14px;background:var(--card)}
.pncs-msg.me{align-self:flex-end;background:var(--me);border-color:transparent}
.pncs-msg.staff{align-self:flex-start}
@media(min-width:768px){.pncs-msg{max-width:78%}}
.pncs-meta{display:flex;flex-wrap:wrap;gap:6px;align-items:center;font-size:12px;color:var(--mu);margin-bottom:4px}
.pncs-meta b{color:var(--tx)}
.pncs-md{word-break:break-word}
.pncs-md p{margin:0 0 8px}.pncs-md p:last-child{margin:0}
.pncs-md pre{background:var(--bg);border:1px solid var(--bd);border-radius:8px;padding:8px;overflow:auto}
.pncs-md code{font-size:13px}
.pncs-md a{color:var(--p);text-decoration:underline}
.pncs-md ul,.pncs-md ol{margin:0 0 8px 20px}
.pncs-att{display:flex;flex-wrap:wrap;gap:8px;margin-top:8px}
.pncs-chip{display:inline-flex;gap:6px;align-items:center;padding:6px 10px;border:1px solid var(--bd);border-radius:8px;background:var(--bg);font-size:13px;max-width:100%}
.pncs-thumb{width:96px;height:72px;object-fit:cover;border-radius:8px;border:1px solid var(--bd);cursor:zoom-in;display:block}
.pncs-tool{display:flex;gap:4px;margin-bottom:6px;flex-wrap:wrap}
.pncs-tool button{min-width:34px;height:32px;border:1px solid var(--bd);border-radius:6px;background:var(--card);color:var(--tx);cursor:pointer;font-weight:600}
.pncs-drop{display:block;border:1.5px dashed var(--bd);border-radius:10px;padding:16px;text-align:center;color:var(--mu);cursor:pointer}
.pncs-drop.is-over{border-color:var(--p);background:var(--soft)}
.pncs-bar{height:4px;background:var(--bd);border-radius:2px;overflow:hidden;margin-top:8px}
.pncs-bar i{display:block;height:100%;background:var(--p)}
.pncs-side dl{margin:0;display:grid;grid-template-columns:auto 1fr;gap:6px 12px}
.pncs-side dt{color:var(--mu)}.pncs-side dd{margin:0;text-align:right;word-break:break-word}
.pncs-hist{list-style:none;margin:0;padding:0;display:grid;gap:8px}
.pncs-int{background:rgba(245,158,11,.12)!important;border:1px dashed var(--wa)!important}
.pncs-star{border:0;background:none;font-size:28px;line-height:1;cursor:pointer;color:var(--bd);padding:0 2px}
.pncs-star.on{color:var(--wa)}
.pncs-bars{display:flex;align-items:flex-end;gap:2px;height:120px}
.pncs-bars>div{flex:1;display:flex;align-items:flex-end;gap:1px;height:100%}
.pncs-bars i{flex:1;background:var(--p);border-radius:2px 2px 0 0;min-height:1px}
.pncs-bars i.r{background:var(--ok)}
.pncs-tbl{width:100%;border-collapse:collapse}
.pncs-tbl th,.pncs-tbl td{text-align:left;padding:8px 10px;border-bottom:1px solid var(--bd)}
.pncs-tbl th{color:var(--mu);font-weight:600;font-size:12px}
.pncs-lb{position:fixed;inset:0;background:rgba(2,6,23,.85);z-index:80;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:12px;padding:16px}
.pncs-lb img{max-width:100%;max-height:80vh;border-radius:8px}
.pncs-note{padding:10px 14px;border-radius:8px;border:1px solid var(--bd);background:var(--soft)}
.pncs .sr-only{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}
</style>
