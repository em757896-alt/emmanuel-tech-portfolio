<script lang="ts">
  import { onMount } from 'svelte'; import { api, fmtMoney } from '#lib/api'; import { notify } from '#lib/store';
  let data:any=null; let loading=true; let from=''; let to=''; let currency='KES';
  async function load(){ loading=true; try{ const q=new URLSearchParams({action:'reports',from,to}); data=await api.get('/index.php?'+q.toString()); currency=data.currency||currency; } catch(e:any){ notify('error',e.message);} finally{loading=false;} }
  onMount(()=>{ const d=new Date(); to=d.toISOString().slice(0,10); const f=new Date(d); f.setDate(f.getDate()-29); from=f.toISOString().slice(0,10); load(); });
  const m=(v:any)=>fmtMoney(v,currency);
</script>
<div class="page-head"><div><p class="eyebrow">INSIGHTS</p><h1>Reports</h1><p>Understand sales, profit and product performance.</p></div>
  <div class="filters"><input class="input date" type="date" bind:value={from}><input class="input date" type="date" bind:value={to}><button class="btn primary" on:click={load}>Apply</button></div>
</div>
{#if loading}<div class="card empty">Loading reports...</div>
{:else if data}
  <div class="kpis">
    <div class="card kpi"><div class="k-label">Gross sales</div><div class="k-value">{m(data.summary.revenue)}</div></div>
    <div class="card kpi"><div class="k-label">Gross profit</div><div class="k-value">{m(data.summary.profit)}</div></div>
    <div class="card kpi"><div class="k-label">Transactions</div><div class="k-value">{Number(data.summary.count||0)}</div></div>
    <div class="card kpi"><div class="k-label">Expenses</div><div class="k-value">{m(data.summary.expenses)}</div></div>
    <div class="card kpi"><div class="k-label">Estimated net</div><div class="k-value">{m(data.summary.net_estimate)}</div><div class="k-note">Revenue minus COGS and expenses</div></div>
  </div>
  <div class="grid2">
    <section class="card panel"><div class="panel-head"><div><h2>Top products</h2><p class="muted">By quantity sold</p></div></div>
      <div class="table-wrap"><table class="table"><thead><tr><th>Product</th><th>Qty</th><th>Revenue</th><th>Profit</th></tr></thead><tbody>
        {#each data.top_products as p}<tr><td><strong>{p.product_name}</strong><div class="muted tiny">{p.sku}</div></td><td>{p.qty}</td><td>{m(p.revenue)}</td><td>{m(p.profit)}</td></tr>{/each}
        {#if !data.top_products?.length}<tr><td colspan="4" class="empty">No sales in this period.</td></tr>{/if}
      </tbody></table></div>
    </section>
    <section class="card panel"><div class="panel-head"><div><h2>Payment mix</h2><p class="muted">Completed sales</p></div></div>
      <div class="pay-list">
        {#each data.payments as p}
          {@const pct = Number(data.summary.revenue)>0 ? Math.round((Number(p.total)/Number(data.summary.revenue))*100):0}
          <div class="pay-row"><div class="pay-top"><span class="cap">{String(p.payment_method||'').replace('_',' ')}</span><strong>{m(p.total)}</strong></div><div class="track"><div class="fill" style="width:{pct}%"></div></div><div class="muted tiny">{p.c} transactions · {pct}%</div></div>
        {/each}
        {#if !data.payments?.length}<div class="empty">No payments in this period.</div>{/if}
      </div>
    </section>
  </div>
{/if}
<style>
  .eyebrow{font-size:11px;font-weight:700;letter-spacing:.12em;color:#6f7674;margin:0 0 8px}
  .filters{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.date{width:auto}
  .kpis{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:16px;margin-bottom:18px}
  .grid2{display:grid;grid-template-columns:1.6fr 1fr;gap:18px}.panel{padding:22px}.panel-head{margin-bottom:16px}.panel-head h2{margin:0;font:700 18px 'Plus Jakarta Sans',sans-serif}.panel-head p{margin:4px 0 0;font-size:13px;color:#6b7270}
  .pay-list{display:flex;flex-direction:column;gap:16px}.pay-top{display:flex;justify-content:space-between;font-size:14px;margin-bottom:8px}.cap{text-transform:capitalize}
  .track{height:8px;background:#efefec;border-radius:999px;overflow:hidden;margin-bottom:6px}.fill{height:100%;background:#1a1a1a;border-radius:999px}
  @media(max-width:1200px){.kpis{grid-template-columns:repeat(3,1fr)}.grid2{grid-template-columns:1fr}}
  @media(max-width:700px){.kpis{grid-template-columns:repeat(2,1fr)}}
</style>
