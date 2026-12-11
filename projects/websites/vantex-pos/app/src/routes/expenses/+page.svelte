<script lang="ts">
  import { onMount } from 'svelte'; import { api, fmtMoney, fmtDate } from '#lib/api'; import { notify } from '#lib/store';
  let items:any[]=[]; let loading=true; let currency='KES'; let f:any={category:'',amount:'',notes:'',expense_date:new Date().toISOString().slice(0,10)};
  async function load(){ loading=true; try{ const r:any=await api.get('/index.php?action=expenses'); items=r.expenses||[]; const me:any=await api.get('/index.php?action=me'); currency=me.store?.currency||currency; } catch(e:any){ notify('error',e.message);} finally{loading=false;} }
  onMount(load);
  async function save(){ try{ await api.post('/index.php?action=expenses',{...f,amount:Number(f.amount)}); notify('success','Expense recorded.'); f={category:'',amount:'',notes:'',expense_date:new Date().toISOString().slice(0,10)}; load(); } catch(e:any){ notify('error',e.message);} }
  const m=(v:any)=>fmtMoney(v,currency);
</script>
<div class="page-head"><div><p class="eyebrow">OPERATIONS</p><h1>Expenses</h1><p>Track operating costs outside product purchases.</p></div></div>
<div class="grid2">
  <section class="card panel"><div class="panel-head"><div><h2>Record expense</h2></div></div>
    <form class="form" on:submit|preventDefault={save}>
      <label><span class="label">Category</span><input class="input" bind:value={f.category} required placeholder="Rent, transport, utilities..."></label>
      <div class="row2"><label><span class="label">Amount</span><input class="input" type="number" min="0" step="0.01" bind:value={f.amount} required></label><label><span class="label">Date</span><input class="input" type="date" bind:value={f.expense_date} required></label></div>
      <label><span class="label">Notes</span><input class="input" bind:value={f.notes}></label>
      <div><button class="btn primary">Save expense</button></div>
    </form>
  </section>
  <section class="card panel"><div class="panel-head"><div><h2>Recent expenses</h2></div></div>
    <div class="table-wrap"><table class="table"><thead><tr><th>Date</th><th>Category</th><th>Amount</th><th>By</th><th>Notes</th></tr></thead><tbody>
      {#each items as e}<tr><td>{fmtDate(e.expense_date)}</td><td><strong>{e.category}</strong></td><td>{m(e.amount)}</td><td class="muted">{e.by_user||'—'}</td><td class="muted">{e.notes||'—'}</td></tr>{/each}
      {#if !items.length}<tr><td colspan="5" class="empty">No expenses recorded.</td></tr>{/if}
    </tbody></table></div>
  </section>
</div>
<style>
  .eyebrow{font-size:11px;font-weight:700;letter-spacing:.12em;color:#6f7674;margin:0 0 8px}
  .grid2{display:grid;grid-template-columns:420px 1fr;gap:18px}.panel{padding:22px}.panel-head{margin-bottom:16px}.panel-head h2{margin:0;font:700 18px 'Plus Jakarta Sans',sans-serif}
  .form{display:flex;flex-direction:column;gap:14px}.row2{display:grid;grid-template-columns:1fr 1fr;gap:14px}
  @media(max-width:1000px){.grid2{grid-template-columns:1fr}}
</style>
