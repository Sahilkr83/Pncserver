@verbatim
<style>
/* ProxTree admin — self-contained, mobile-first styles (no Tailwind build needed). Works in light and dark. */
.pt-wrap{display:flex;flex-direction:column;gap:1.25rem;min-width:0;max-width:100%}
.pt-wrap code{overflow-wrap:anywhere}
.pt-muted{opacity:.7}
.pt-small{font-size:.8125rem}

/* alerts */
.pt-alert{border:1px solid rgba(245,158,11,.55);background:rgba(245,158,11,.12);border-radius:.75rem;padding:.75rem 1rem;font-size:.875rem;line-height:1.45;margin-bottom:1rem;overflow-wrap:anywhere}
.pt-wrap>.pt-alert{margin-bottom:0}
.pt-alert--danger{border-color:rgba(239,68,68,.55);background:rgba(239,68,68,.12)}
.pt-alert--ok{border-color:rgba(34,197,94,.55);background:rgba(34,197,94,.12)}
.pt-alert--info{border-color:rgba(99,102,241,.5);background:rgba(99,102,241,.1)}
.pt-alert p+p{margin-top:.25rem}
.pt-alert-title{font-weight:600}

/* cards + tiles */
.pt-card{border:1px solid rgba(128,128,128,.3);border-radius:.75rem;padding:1rem;min-width:0}
.pt-tiles{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.625rem}
.pt-tile{border:1px solid rgba(128,128,128,.3);border-radius:.75rem;padding:.625rem .75rem;min-width:0}
.pt-tile-label{font-size:.72rem;opacity:.65}
.pt-tile-value{font-size:1.25rem;font-weight:600;line-height:1.3;overflow-wrap:anywhere}
@media (min-width:768px){.pt-tiles{grid-template-columns:repeat(auto-fit,minmax(9rem,1fr));gap:.75rem}.pt-tile-value{font-size:1.5rem}}

/* chips */
.pt-chip{display:inline-block;border-radius:.375rem;padding:.05rem .4rem;font-size:.72rem;font-weight:500;margin-left:.4rem;vertical-align:middle;background:rgba(245,158,11,.18)}
.pt-chip--danger{background:rgba(239,68,68,.18)}

/* toolbars / forms */
.pt-toolbar{display:flex;flex-wrap:wrap;align-items:center;gap:.5rem .75rem;margin-bottom:1rem}
.pt-field{flex:1 1 11rem;min-width:0;max-width:20rem}
.pt-search{width:100%;max-width:22rem}
.pt-grid{display:grid;gap:.75rem;grid-template-columns:minmax(0,1fr)}
@media (min-width:640px){.pt-grid-2{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media (min-width:768px){.pt-grid-3{grid-template-columns:repeat(3,minmax(0,1fr))}}
.pt-label{display:block;font-size:.875rem;font-weight:500;margin-bottom:.25rem}
.pt-hint{font-size:.75rem;opacity:.65;margin-top:.25rem}
.pt-textarea{width:100%;border-radius:.5rem;border:1px solid rgba(128,128,128,.4);background:rgba(128,128,128,.06);padding:.5rem .75rem;font-size:.875rem;color:inherit}
.pt-file{display:block;max-width:100%;font-size:.875rem}
.pt-actions{display:flex;flex-wrap:wrap;align-items:center;gap:.5rem}
.pt-stack{display:flex;flex-direction:column;gap:.5rem}

/* node card header */
.pt-node-head{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-start;gap:.75rem 1rem}
.pt-node-name{display:flex;flex-wrap:wrap;align-items:center;gap:.5rem;font-weight:600;font-size:1rem}
.pt-meta{font-size:.8125rem;opacity:.7;overflow-wrap:anywhere;margin-top:.15rem}
.pt-divider{border-top:1px solid rgba(128,128,128,.3);margin-top:1.25rem;padding-top:1rem}

/* status pills */
.pt-pill{display:inline-block;border-radius:9999px;padding:.1rem .6rem;font-size:.75rem;font-weight:600;line-height:1.35;white-space:nowrap;border:1px solid rgba(128,128,128,.4);background:rgba(128,128,128,.15)}
.pt-pill--active{border-color:rgba(99,102,241,.55);background:rgba(99,102,241,.18)}
.pt-pill--free{border-color:rgba(34,197,94,.55);background:rgba(34,197,94,.16)}
.pt-pill--warn{border-color:rgba(245,158,11,.55);background:rgba(245,158,11,.16)}
.pt-pill--off{border-color:rgba(128,128,128,.45);background:rgba(128,128,128,.15)}
.pt-mono{font-family:ui-monospace,SFMono-Regular,Menlo,monospace}

/* customers */
.pt-cust{border:1px solid rgba(128,128,128,.3);border-radius:.75rem;background:rgba(128,128,128,.04)}
.pt-cust[open]{background:rgba(128,128,128,.07)}
.pt-cust-head{display:flex;flex-wrap:wrap;align-items:center;gap:.5rem .75rem;padding:.65rem .85rem;cursor:pointer;list-style:none}
.pt-cust-head::-webkit-details-marker{display:none}
.pt-cust-head::after{content:"\25BE";margin-left:auto;opacity:.6;transition:transform .15s}
.pt-cust[open] .pt-cust-head::after{transform:rotate(180deg)}
.pt-avatar{flex:none;display:inline-flex;align-items:center;justify-content:center;width:2.1rem;height:2.1rem;border-radius:9999px;background:rgba(99,102,241,.2);font-weight:700;font-size:.9rem}
.pt-cust-id{display:flex;flex-direction:column;min-width:0;flex:1 1 10rem}
.pt-cust-email{font-weight:600;overflow-wrap:anywhere}
.pt-cust-stats{display:flex;flex-wrap:wrap;align-items:center;gap:.4rem;font-size:.8125rem}
.pt-stat b{font-weight:700}
.pt-prows{border-top:1px solid rgba(128,128,128,.25);padding:.35rem .85rem .6rem}
.pt-prow{display:flex;flex-wrap:wrap;align-items:center;gap:.25rem .75rem;padding:.4rem 0;border-bottom:1px solid rgba(128,128,128,.12);font-size:.875rem}
.pt-prow:last-child{border-bottom:0}
.pt-prow .pt-pill{margin-left:auto}
.pt-svc{border-top:1px solid rgba(128,128,128,.25);padding:.7rem .85rem}
.pt-svc-head{display:flex;flex-wrap:wrap;align-items:center;gap:.25rem .6rem;margin-bottom:.4rem}
.pt-svc-title{font-weight:600}
.pt-svc-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(8rem,1fr));gap:.5rem .9rem;margin:.3rem 0 .5rem}
.pt-svc-grid>div{display:flex;flex-direction:column}
@media (max-width:767px){.pt-cust-stats{width:100%;padding-left:2.85rem}.pt-cust-head::after{position:absolute;right:.85rem}.pt-cust{position:relative}}

/* collapsible Add IPs header */
.pt-addhead{display:flex;align-items:center;justify-content:space-between;gap:.75rem}

/* node IP list: compact rows (IP + status + arrow), actions open on arrow */
.pt-iplist{display:flex;flex-direction:column;gap:.5rem}
.pt-ipgroup{border-radius:.5rem;background:rgba(128,128,128,.08);padding:.4rem .75rem;font-size:.75rem;font-weight:600;margin-top:.5rem;overflow-wrap:anywhere}
.pt-ipgroup:first-child{margin-top:0}
.pt-ipgroup-meta{font-weight:400;opacity:.7;margin-left:.4rem}
.pt-ip{border:1px solid rgba(128,128,128,.3);border-radius:.75rem;background:rgba(128,128,128,.04);min-width:0}
.pt-ip-head{display:flex;align-items:center;gap:.6rem;padding:.55rem .75rem}
.pt-ip-addr{flex:1 1 auto;min-width:0;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-weight:600;font-size:.95rem;overflow-wrap:anywhere}
.pt-ip-status{flex:none}
.pt-ip-arrow{flex:none;display:inline-flex;align-items:center;justify-content:center;width:2rem;height:2rem;border-radius:.5rem;border:1px solid rgba(128,128,128,.35);background:rgba(128,128,128,.1);cursor:pointer;color:inherit;transition:transform .15s}
.pt-ip-arrow:hover{background:rgba(128,128,128,.2)}
.pt-ip-arrow.is-open{transform:rotate(180deg)}
.pt-ip-body{border-top:1px solid rgba(128,128,128,.25);padding:.65rem .75rem .75rem}
.pt-ip-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(8rem,1fr));gap:.5rem .9rem;margin-bottom:.65rem;font-size:.875rem}
.pt-ip-grid>div{display:flex;flex-direction:column;gap:.15rem;align-items:flex-start}
.pt-ip-label{font-size:.68rem;letter-spacing:.03em;text-transform:uppercase;opacity:.6}
.pt-ip-actions{display:flex;flex-wrap:wrap;gap:.5rem;border-top:1px solid rgba(128,128,128,.2);padding-top:.65rem}

/* tables: normal on desktop, stacked cards on phones (labels come from data-label) */
.pt-table{width:100%;font-size:.875rem;border-collapse:collapse}
.pt-table th{text-align:left;font-weight:500;opacity:.7;padding:.5rem .75rem .5rem 0;border-bottom:1px solid rgba(128,128,128,.3);white-space:nowrap}
.pt-table td{padding:.5rem .75rem .5rem 0;border-bottom:1px solid rgba(128,128,128,.15);vertical-align:middle}
.pt-table th.pt-actions-cell,.pt-table td.pt-actions-cell{text-align:right;white-space:nowrap}
.pt-table tr.pt-row-span td{padding-left:.5rem}
.pt-table tr.pt-row-group td{background:rgba(128,128,128,.08);font-size:.75rem;font-weight:600}
@media (max-width:767px){
  .pt-table,.pt-table tbody{display:block;width:100%}
  .pt-table thead{display:none}
  .pt-table tr{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.125rem .875rem;position:relative;border:1px solid rgba(128,128,128,.3);border-radius:.75rem;padding:.625rem .875rem;margin-bottom:.625rem;background:rgba(128,128,128,.04)}
  .pt-table tr.pt-row-span{display:block;border:0;padding:0;background:none;margin-bottom:.5rem}
  .pt-table tr.pt-row-group{display:block;border:0;background:none;padding:0;margin:.75rem 0 .5rem}
  .pt-table tr.pt-row-group td{border-radius:.5rem;padding:.4rem .75rem}
  .pt-table td{display:block;min-width:0;padding:.3rem 0;border:0;text-align:left;overflow-wrap:anywhere;white-space:normal!important;max-width:none!important;overflow:visible!important;text-overflow:clip!important}
  .pt-table td::before{content:attr(data-label);display:block;font-size:.68rem;letter-spacing:.03em;text-transform:uppercase;opacity:.6;margin-bottom:.1rem}
  .pt-table td.pt-primary{grid-column:1/-1;font-weight:600;font-size:.95rem}
  .pt-table td.pt-primary::before,.pt-table td.pt-span::before,.pt-table td[data-label=""]::before{display:none}
  .pt-table td.pt-span{display:block;grid-column:1/-1}
  .pt-table td[data-label=""]{position:absolute;top:.55rem;right:.75rem;padding:0;width:auto}
  .pt-table td.pt-actions-cell{grid-column:1/-1;display:flex;flex-wrap:wrap;gap:.5rem;text-align:left;margin-top:.35rem;padding-top:.6rem;border-top:1px solid rgba(128,128,128,.2)}
  .pt-table td.pt-actions-cell::before{display:none}
  .pt-table td.pt-actions-cell .fi-btn{flex:1 1 auto}
  .pt-search,.pt-field{max-width:none;flex-basis:100%}
  .pt-node-head .pt-actions{width:100%}
  .pt-node-head .pt-actions .fi-btn{flex:1 1 auto}
  .pt-actions-wide .fi-btn{flex:1 1 auto}
  .fi-header-heading{font-size:1.375rem!important;line-height:1.3!important}
}
</style>
@endverbatim
