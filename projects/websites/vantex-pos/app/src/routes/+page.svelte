<script lang="ts">
  import { onMount } from 'svelte';
  import { api, fmtMoney } from '#lib/api';
  import { session } from '#lib/store';
  import { ArrowUpRight, TrendingUp, Package, AlertTriangle } from 'lucide-svelte';

  let data:any=null; let loading=true; let error=''; let range='today'; let from=''; let to='';
  async function load(){
    loading=true; error='';
    try{
      const q = new URLSearchParams({action:'dashboard', range});
      if(range==='custom'){ q.set('from',from); q.set('to',to); }
      data = await api.get('/index.php?'+q.toString());
    } catch(e:any){ error=e.message||'Failed to load dashboard.'; }
    finally{ loading=false; }
  }
  onMount(()=>{ const d=new Date().toISOString().slice(0,10); from=d; to=d; load(); });
  $: currency = data?.currency || $session.store?.currency || 'KES';
  function m(v:any){ return fmtMoney(v, currency); }
  $: maxChart = Math.max(1, ...(data?.chart?.values||[0]).map((n:any)=>Number(n)));
</script>

<div class="page-head">
  <div>
    <p class="eyebrow">BUSINESS OVERVIEW</p>
    <h1>Overview</h1>
    <p>Track sales, inventory and store performance at a glance.</p>
  </div>
  <div class="actions">
    <div class="filters">
      <select class="input range" bind:value={range} on:change={load}>
        <option value="today">Today</option><option value="yesterday">Yesterday</option><option value="7d">Last 7 days</option><option value="30d">Last 30 days</option><option value="month">This month</option><option value="custom">Custom</option>
      </select>
      {#if range==='custom'}
        <input class="input date" type="date" bind:value={from}><input class="input date" type="date" bind:value={to}><button class="btn" on:click={load}>Apply</button>
      {/if}
    </div>
    <a class="btn primary" href="/pos/pos">New sale <ArrowUpRight size={16}/></a>
  </div>
</div>

{#if error}<div class="alert-error card">{error}</div>{/if}
{#if loading}<div class="skeletons"><div class="sk card"></div><div class="sk card"></div><div class="sk card"></div><div class="sk card"></div></div>
{:else if data}
  <div class="kpis">
    <div class="card kpi"><div class="k-label">Gross sales</div><div class="k-value">{m(data.summary.gross_sales)}</div><div class="k-note">{data.range_label}</div></div>
    <div class="card kpi"><div class="k-label">Net sales</div><div class="k-value">{m(data.summary.net_sales)}</div><div class="k-note">After discounts</div></div>
    <div class="card kpi"><div class="k-label">Transactions</div><div class="k-value">{Number(data.summary.transactions||0).toLocaleString()}</div><div class="k-note">Completed sales</div></div>
    <div class="card kpi"><div class="k-label">Average sale</div><div class="k-value">{m(data.summary.avg_order)}</div><div class="k-note">Per transaction</div></div>
    <div class="card kpi"><div class="k-label">Gross profit</div><div class="k-value">{m(data.summary.gross_profit)}</div><div class="k-note">{data.summary.margin}% margin</div></div>
    <div class="card kpi"><div class="k-label">Inventory value</div><div class="k-value">{m(data.stats.stock_value)}</div><div class="k-note">{Number(data.stats.units||0).toLocaleString()} units in stock</div></div>
  </div>

  <div class="grid-main">
    <section class="card panel">
      <div class="panel-head"><div><h2>Sales performance</h2><p class="muted">Revenue over the selected period</p></div><div class="pill">{data.range_label}</div></div>
      <div class="chart">
        {#each data.chart.labels as label, i}
          <div class="bar-col">
            <div class="bar-wrap"><div class="bar" style="height:{Math.max(3,(Number(data.chart.values[i]||0)/maxChart)*100)}%" title={label + ': ' + m(data.chart.values[i])}></div></div>
            <div class="bar-label">{label}</div>
          </div>
        {/each}
      </div>
    </section>

    <section class="card panel">
      <div class="panel-head"><div><h2>Payment mix</h2><p class="muted">Completed sales by method</p></div></div>
      <div class="pay-list">
        {#each data.payments as p}
          {@const pct = Number(data.summary.revenue)>0 ? Math.round((Number(p.total)/Number(data.summary.revenue))*100) : 0}
          <div class="pay-row">
            <div class="pay-top"><span class="pay-name">{String(p.payment_method||'').replace('_',' ')}</span><strong>{m(p.total)}</strong></div>
            <div class="track"><div class="fill" style="width:{pct}%"></div></div>
            <div class="muted tiny">{p.c} transactions · {pct}%</div>
          </div>
        {/each}
        {#if !data.payments?.length}<div class="empty">No completed sales in this period.</div>{/if}
      </div>
    </section>
  </div>

  <div class="grid-main">
    <section class="card panel">
      <div class="panel-head"><div><h2>Recent transactions</h2><p class="muted">Latest sales activity</p></div><a class="link" href="/pos/sales">View all</a></div>
      <div class="table-wrap"><table class="table"><thead><tr><th>Receipt</th><th>Cashier</th><th>Method</th><th>Total</th><th>Status</th></tr></thead><tbody>
        {#each data.recent_sales as s}
          <tr><td><a class="rlink" href={`$/pos/receipt?id=${s.id}`}>{s.receipt_no}</a></td><td>{s.cashier||'—'}</td><td class="cap">{String(s.payment_method||'').replace('_',' ')}</td><td><strong>{m(s.total)}</strong></td><td><span class="pill {s.status==='completed'?'good':'warn'}">{s.status}</span></td></tr>
        {/each}
        {#if !data.recent_sales?.length}<tr><td colspan="5" class="empty">No sales yet.</td></tr>{/if}
      </tbody></table></div>
    </section>
    <section class="card panel">
      <div class="panel-head"><div><h2>Stock attention</h2><p class="muted">Products at or below reorder level</p></div><div class="pill warn">{data.low_stock?.length||0} items</div></div>
      <div class="list">
        {#each data.low_stock as p}
          <div class="list-row"><div><div class="pname">{p.name}</div><div class="muted tiny">{p.sku} · Reorder at {p.reorder_level}</div></div><span class="pill bad">{p.quantity} left</span></div>
        {/each}
        {#if !data.low_stock?.length}<div class="empty good-empty"><Package size={22}/><span>All stocked items are healthy.</span></div>{/if}
      </div>
    </section>
  </div>
{/if}

<style>
  .eyebrow{font-size:11px;font-weight:700;letter-spacing:.12em;color:#6f7674;margin:0 0 8px}
  .actions{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
  .filters{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
  .range{width:auto;min-width:150px}.date{width:auto}
  .kpis{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:16px;margin-bottom:20px}
  .grid-main{display:grid;grid-template-columns:1.7fr 1fr;gap:18px;margin-bottom:18px}
  .panel{padding:22px}
  .panel-head{display:flex;justify-content:space-between;gap:16px;align-items:flex-start;margin-bottom:18px;flex-wrap:wrap}
  .panel-head h2{margin:0;font:700 18px 'Plus Jakarta Sans',sans-serif;letter-spacing:-.02em}
  .panel-head p{margin:4px 0 0;font-size:13px}
  .chart{height:290px;display:flex;align-items:flex-end;gap:10px;padding-top:10px}
  .bar-col{flex:1;min-width:0;display:flex;flex-direction:column;align-items:center;height:100%}
  .bar-wrap{flex:1;width:100%;display:flex;align-items:flex-end}
  .bar{width:100%;background:linear-gradient(180deg,#2a2d2b,#8a8e8b);border-radius:8px 8px 2px 2px;min-height:2px;transition:height .5s ease}
  .bar:hover{background:#111}
  .bar-label{margin-top:10px;font-size:10px;color:#7a8280;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:100%}
  .pay-list{display:flex;flex-direction:column;gap:16px}
  .pay-top{display:flex;justify-content:space-between;font-size:14px;margin-bottom:8px}.pay-name{text-transform:capitalize}
  .track{height:8px;background:#efefec;border-radius:999px;overflow:hidden;margin-bottom:6px}
  .fill{height:100%;background:#1a1a1a;border-radius:999px}
  .table-wrap{overflow:auto}
  .rlink{color:#111;font-weight:600;text-decoration:underline;text-underline-offset:3px}
  .cap{text-transform:capitalize}
  .list{display:flex;flex-direction:column}
  .list-row{display:flex;justify-content:space-between;align-items:center;gap:16px;padding:14px 0;border-bottom:1px solid #efefec}
  .list-row:last-child{border-bottom:0}
  .pname{font-weight:600;font-size:14px;margin-bottom:2px}
  .link{font-size:13px;font-weight:600;color:#111;text-decoration:underline;text-underline-offset:3px}
  .alert-error{padding:16px 18px;color:#c14a3f;background:#fff8f7;margin-bottom:16px}
  .skeletons{display:grid;grid-template-columns:repeat(4,1fr);gap:16px}.sk{height:120px;background:linear-gradient(90deg,#f3f3f1,#fafaf9,#f3f3f1);background-size:200% 100%;animation:sh 1.2s infinite}
  .good-empty{display:flex;flex-direction:column;gap:10px;align-items:center}
  @keyframes sh{0%{background-position:200% 0}100%{background-position:-200% 0}}
  @media (max-width:1200px){.kpis{grid-template-columns:repeat(3,1fr)}.grid-main{grid-template-columns:1fr}}
  @media (max-width:700px){.kpis{grid-template-columns:repeat(2,1fr)}.chart{height:220px}}
</style>
