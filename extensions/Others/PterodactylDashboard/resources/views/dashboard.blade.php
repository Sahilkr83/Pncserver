<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>Game Servers - {{ $appName }}</title>
<style>
:root{--bg:#0a0f1c;--panel:#0f172a;--card:#111b30;--line:#1f2b47;--text:#e6ebf5;--muted:#8a97b3;--green:#22c55e;--green2:#16a34a;--amber:#f59e0b;--red:#ef4444;--gray:#64748b}
*{box-sizing:border-box}html,body{margin:0}
body{background:var(--bg);color:var(--text);font:14px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;display:flex;min-height:100vh}
a{color:inherit;text-decoration:none}
aside{width:230px;background:var(--panel);border-right:1px solid var(--line);padding:20px 14px;position:sticky;top:0;height:100vh;flex-shrink:0}
.brand{font-weight:700;font-size:18px;padding:4px 10px 18px;display:flex;align-items:center;gap:8px}
.brand i{width:10px;height:10px;border-radius:50%;background:var(--green);box-shadow:0 0 10px var(--green)}
.nav a{display:block;padding:9px 12px;border-radius:9px;color:var(--muted);margin-bottom:3px;transition:.15s}
.nav a:hover{background:#16223d;color:var(--text)}.nav a.on{background:rgba(34,197,94,.12);color:var(--green)}
.hint{margin:18px 10px 0;font-size:12px;color:var(--muted)}
main{flex:1;padding:26px;min-width:0}
.top{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:20px}
h1{font-size:22px;margin:0}.sub{color:var(--muted);font-size:12px}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(340px,1fr));gap:18px}
.card{background:var(--card);border:1px solid var(--line);border-radius:14px;padding:18px;display:flex;flex-direction:column;gap:14px;transition:.2s}
.card:hover{border-color:#2b3b61}
.row{display:flex;justify-content:space-between;align-items:flex-start;gap:10px}
.name{font-weight:650;font-size:16px;word-break:break-word}.meta{color:var(--muted);font-size:12px}
.badge{display:inline-flex;align-items:center;gap:6px;padding:3px 10px;border-radius:99px;font-size:12px;font-weight:600;white-space:nowrap;background:#1a2540;color:var(--muted)}
.badge:before{content:"";width:7px;height:7px;border-radius:50%;background:currentColor}
.b-on{color:var(--green);background:rgba(34,197,94,.12)}.b-warn{color:var(--amber);background:rgba(245,158,11,.12)}
.b-off{color:var(--gray)}.b-bad{color:var(--red);background:rgba(239,68,68,.12)}
.metric{margin-bottom:8px}.mh{display:flex;justify-content:space-between;font-size:12px;color:var(--muted);margin-bottom:4px}.mh b{color:var(--text);font-weight:600}
.bar{height:6px;background:#1a2540;border-radius:99px;overflow:hidden}.bar span{display:block;height:100%;width:0;background:var(--green);border-radius:99px;transition:width .4s}
.bar.hi span{background:var(--amber)}.bar.crit span{background:var(--red)}
.addr{font-family:ui-monospace,Menlo,monospace;font-size:12px;background:#0b1325;border:1px solid var(--line);border-radius:8px;padding:6px 10px;color:var(--text);word-break:break-all}
.bill{background:#0d1629;border:1px solid var(--line);border-radius:10px;padding:10px 12px;font-size:12px;color:var(--muted);display:grid;gap:4px}
.bill b{color:var(--text);font-weight:600}
.btns{display:flex;gap:8px;flex-wrap:wrap}
.btn{border:1px solid var(--line);background:#16223d;color:var(--text);padding:7px 13px;border-radius:9px;font:inherit;font-size:13px;cursor:pointer;transition:.15s}
.btn:hover:not(:disabled){border-color:var(--green);color:var(--green)}.btn:disabled{opacity:.4;cursor:not-allowed}
.btn.pri{background:var(--green2);border-color:var(--green2);color:#fff}.btn.pri:hover:not(:disabled){background:var(--green);color:#04210f}
.btn.dan:hover:not(:disabled){border-color:var(--red);color:var(--red)}
.chips{display:flex;gap:6px;flex-wrap:wrap}.chips a{font-size:11px;color:var(--muted);border:1px solid var(--line);padding:3px 9px;border-radius:99px}.chips a:hover{color:var(--green);border-color:var(--green)}
.banner{padding:12px 14px;border-radius:10px;margin-bottom:16px;border:1px solid var(--line);background:#1a2540}
.banner.err{border-color:rgba(239,68,68,.4);background:rgba(239,68,68,.08)}
.empty{text-align:center;padding:60px 20px;color:var(--muted);border:1px dashed var(--line);border-radius:14px}
dialog{background:var(--panel);color:var(--text);border:1px solid var(--line);border-radius:14px;padding:22px;max-width:380px}
dialog::backdrop{background:rgba(0,0,0,.6)}dialog p{margin:0 0 16px}dialog .btns{justify-content:flex-end}
#toast{position:fixed;right:18px;bottom:18px;padding:11px 16px;border-radius:10px;background:#16223d;border:1px solid var(--line);opacity:0;transform:translateY(8px);transition:.25s;pointer-events:none;max-width:320px}
#toast.show{opacity:1;transform:none}#toast.ok{border-color:var(--green)}#toast.bad{border-color:var(--red)}
@media(max-width:820px){body{flex-direction:column}aside{width:100%;height:auto;position:static;display:flex;flex-wrap:wrap;gap:6px;align-items:center;padding:12px}.brand{padding:0 8px 0 4px}.nav{display:flex;gap:4px;flex-wrap:wrap}.nav a{margin:0}.hint{display:none}main{padding:16px}.grid{grid-template-columns:1fr}}
</style>
</head>
<body>
<aside>
  <div class="brand"><i></i>{{ $appName }}</div>
  <nav class="nav">
    <a class="on" href="{{ url('/game-dashboard') }}">Overview</a>
    <a href="{{ $links['services'] }}">My Services</a>
    <a href="{{ $links['invoices'] }}">Billing &amp; Renewals</a>
  </nav>
  <div class="hint">Console, Files, Backups, Databases, Schedules, Subusers and Settings open in the game panel from each server card.</div>
</aside>
<main>
  <div class="top">
    <div><h1>Your game servers</h1><div class="sub" id="updated">&nbsp;</div></div>
    <button class="btn" id="refreshAll" type="button">Refresh</button>
  </div>

  @if(!$configured)
    <div class="banner err">The dashboard is not configured yet. An administrator must set the panel URL and API keys in the extension settings.</div>
  @endif
  @if($error)<div class="banner err">{{ $error }}</div>@endif

  @if($configured && count($cards) === 0 && !$error)
    <div class="empty">You do not have any game servers yet.</div>
  @endif

  <div class="grid">
  @foreach($cards as $c)
    <article class="card" data-service="{{ $c['id'] }}" data-res="{{ $c['resources_url'] }}" data-power="{{ $c['power_url'] }}"
             data-status="{{ $c['status'] }}" data-mem="{{ $c['memory_mb'] }}" data-disk="{{ $c['disk_mb'] }}" data-cpu="{{ $c['cpu_pct'] }}">
      <div class="row">
        <div>
          <div class="name">{{ $c['name'] }}</div>
          <div class="meta">{{ $c['game'] ?? 'Game server' }}@if($c['software']) &middot; {{ $c['software'] }}@endif</div>
        </div>
        <div style="text-align:right;display:grid;gap:5px;justify-items:end">
          <span class="badge b-off js-state">Checking...</span>
          @if($c['status'] === 'suspended')<span class="badge b-bad">Service suspended</span>
          @elseif($c['status'] === 'pending')<span class="badge b-warn">Pending activation</span>@endif
        </div>
      </div>

      @if($c['address'])<div class="addr">{{ $c['address'] }}</div>@endif

      <div>
        <div class="metric"><div class="mh"><span>CPU</span><b class="js-cpu">-</b></div><div class="bar js-cpu-bar"><span></span></div></div>
        <div class="metric"><div class="mh"><span>Memory</span><b class="js-mem">-</b></div><div class="bar js-mem-bar"><span></span></div></div>
        <div class="metric"><div class="mh"><span>Disk used</span><b class="js-disk">-</b></div><div class="bar js-disk-bar"><span></span></div></div>
        <div class="mh" style="margin:0"><span>Network</span><b class="js-net" style="color:var(--text)">-</b></div>
      </div>

      <div class="bill">
        <div>Expires: <b>{{ $c['expires_at'] ?? '-' }}</b>@if($c['days_left'] !== null) ({{ $c['days_left'] >= 0 ? $c['days_left'].' days left' : abs($c['days_left']).' days overdue' }})@endif</div>
        <div>Renewal: <b>{{ count($c['unpaid']) ? 'Payment due' : 'Up to date' }}</b></div>
        @foreach($c['unpaid'] as $inv)<div>Unpaid invoice <b>{{ $inv['number'] }}</b>@if($inv['due']) due {{ $inv['due'] }}@endif</div>@endforeach
      </div>

      <div class="btns">
        <button class="btn pri" type="button" data-signal="start" disabled>Start</button>
        <button class="btn" type="button" data-signal="restart" disabled>Restart</button>
        <button class="btn dan" type="button" data-signal="stop" disabled>Stop</button>
      </div>
      <div class="btns">
        <a class="btn" href="{{ $c['panel']['Console'] }}" target="_blank" rel="noopener">Open Console</a>
        <a class="btn" href="{{ $c['service_url'] }}">Manage Server</a>
        @if(count($c['unpaid']))<a class="btn pri" href="{{ $c['unpaid'][0]['url'] }}">Pay invoice</a>@endif
        @if($c['upgrade_url'])<a class="btn" href="{{ $c['upgrade_url'] }}">Upgrade</a>@endif
      </div>
      <div class="chips">
        @foreach($c['panel'] as $label => $url)@if($label !== 'Console')<a href="{{ $url }}" target="_blank" rel="noopener">{{ $label }}</a>@endif @endforeach
      </div>
    </article>
  @endforeach
  </div>
</main>

<dialog id="confirm"><p id="confirmText"></p><div class="btns"><button class="btn" id="cNo" type="button">Cancel</button><button class="btn pri" id="cYes" type="button">Confirm</button></div></dialog>
<div id="toast"></div>

<script>
(function(){
  var POLL = {{ (int) $poll }} * 1000;
  var csrf = document.querySelector('meta[name=csrf-token]').content;
  var cards = Array.prototype.slice.call(document.querySelectorAll('.card[data-service]'));

  function fmt(b){ if(b==null) return null; var u=['B','KiB','MiB','GiB','TiB'],i=0; b=Number(b); while(b>=1024&&i<4){b/=1024;i++} return b.toFixed(i?1:0)+' '+u[i]; }
  function mb(m){ return fmt(m*1048576); }
  function q(c,s){ return c.querySelector(s); }
  function set(c,s,t){ var e=q(c,s); if(e) e.textContent=t; }
  function bar(c,s,pct){ var e=q(c,s); if(!e) return; var p=Math.max(0,Math.min(100,pct||0)); e.firstElementChild.style.width=p+'%'; e.className='bar'+(p>=90?' crit':p>=75?' hi':''); }
  function toast(msg,ok){ var t=document.getElementById('toast'); t.textContent=msg; t.className='show '+(ok?'ok':'bad'); clearTimeout(t._t); t._t=setTimeout(function(){t.className='';},3500); }
  function badge(c,cls,text){ var e=q(c,'.js-state'); e.className='badge js-state '+cls; e.textContent=text; }
  function buttons(c,state,allowed){
    c.querySelectorAll('[data-signal]').forEach(function(b){
      var s=b.getAttribute('data-signal'), on=false;
      if(allowed && !c._busy){ on = s==='start' ? state==='offline' : (state==='running'||state==='starting'); }
      b.disabled=!on;
    });
  }

  async function refresh(c){
    try{
      var r = await fetch(c.dataset.res,{headers:{'Accept':'application/json'},credentials:'same-origin'});
      if(!r.ok) throw new Error(r.status);
      var d = await r.json(), st = d.state, active = c.dataset.status==='active' && !d.suspended;
      c._state = st;
      if(d.suspended) badge(c,'b-bad','Panel suspended');
      else if(st==='running') badge(c,'b-on','Online');
      else if(st==='starting'||st==='stopping') badge(c,'b-warn', st==='starting'?'Starting':'Stopping');
      else if(st==='offline') badge(c,'b-off','Offline');
      else badge(c,'b-off','Unknown');

      var live = st==='running'||st==='starting'||st==='stopping';
      var memL = Number(c.dataset.mem), diskL = Number(c.dataset.disk), cpuL = Number(c.dataset.cpu);
      set(c,'.js-cpu', live && d.cpu!=null ? d.cpu.toFixed(1)+'%'+(cpuL>0?' of '+cpuL+'%':'') : '-');
      bar(c,'.js-cpu-bar', live && d.cpu!=null ? (cpuL>0 ? d.cpu/cpuL*100 : Math.min(d.cpu,100)) : 0);
      set(c,'.js-mem', live && d.memory_bytes!=null ? fmt(d.memory_bytes)+(memL>0?' of '+mb(memL):' (no limit)') : '-');
      bar(c,'.js-mem-bar', live && d.memory_bytes!=null && memL>0 ? d.memory_bytes/(memL*1048576)*100 : 0);
      set(c,'.js-disk', d.disk_bytes!=null ? fmt(d.disk_bytes)+(diskL>0?' of '+mb(diskL)+' allocated':' (no limit)') : 'unavailable');
      bar(c,'.js-disk-bar', d.disk_bytes!=null && diskL>0 ? d.disk_bytes/(diskL*1048576)*100 : 0);
      set(c,'.js-net', live && d.rx!=null ? 'down '+fmt(d.rx)+' / up '+fmt(d.tx) : '-');
      buttons(c, st, active);
    }catch(e){
      badge(c,'b-warn','Unavailable'); ['.js-cpu','.js-mem','.js-disk','.js-net'].forEach(function(s){set(c,s,'-');}); buttons(c,null,false);
    }
  }
  function refreshAll(){ document.getElementById('updated').textContent='Updating...'; return Promise.all(cards.map(refresh)).then(function(){ document.getElementById('updated').textContent='Updated '+new Date().toLocaleTimeString(); }); }

  function ask(text){
    return new Promise(function(res){
      var d=document.getElementById('confirm'); document.getElementById('confirmText').textContent=text;
      var done=function(v){ d.close(); res(v); };
      document.getElementById('cYes').onclick=function(){done(true)};
      document.getElementById('cNo').onclick=function(){done(false)};
      d.showModal();
    });
  }

  cards.forEach(function(c){
    c.querySelectorAll('[data-signal]').forEach(function(b){
      b.addEventListener('click', async function(){
        var sig=b.getAttribute('data-signal');
        if(c._busy) return;
        if(sig!=='start'){
          var ok = await ask((sig==='stop'?'Stop':'Restart')+' this server? Players will be disconnected.');
          if(!ok) return;
        }
        c._busy=true; buttons(c,c._state,false);
        try{
          var r = await fetch(c.dataset.power,{method:'POST',credentials:'same-origin',headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':csrf},body:JSON.stringify({signal:sig})});
          var d = await r.json().catch(function(){return {};});
          if(!r.ok) throw new Error(d.error || 'Action failed');
          toast('Action sent: '+sig,true);
          setTimeout(function(){refresh(c)},2000); setTimeout(function(){refresh(c)},6000);
        }catch(e){ toast(e.message||'Action failed',false); }
        setTimeout(function(){ c._busy=false; refresh(c); },5000);
      });
    });
  });

  document.getElementById('refreshAll').addEventListener('click', refreshAll);
  refreshAll();
  setInterval(function(){ if(!document.hidden) refreshAll(); }, POLL);
})();
</script>
</body>
</html>
