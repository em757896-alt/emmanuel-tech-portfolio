<script lang="ts">
  import { onMount } from 'svelte'; import { api, fmtMoney, fmtDate } from '#lib/api'; import { notify } from '#lib/store';
  let customers:any[]=[]; let loading=true; let q=''; let form:any={name:'',phone:'',email:'',notes:''}; let currency='KES';
  async function load(){ loading=true; try{ const r:any=await api.get('/index.php?action=customers'+(q?'&q='+encodeURIComponent(q):'')); customers=r.customers||[]; const me:any=await api.get('/index.php?action=me'); currency=me.store?.currency||currency; } catch(e:any){ notify('error',e.message);} finally{loading=false;} }
  onMount(load);
  async function save(){ try{ await api.post('/index.php?action=customers',form); notify('success','Customer saved.'); form={name:'',phone:'',email:'',notes:''}; load(); } catch(e:any){ notify('error',e.message);} }
  const m=(v:any)=>fmtMoney(v,currency);
</script>
<div class="page-head"><div><p class="eyebrow">CUSTOMERS</p><h1>Customers</h1><p>Keep customer details and purchase history.</p></div></div>
<div class="grid2">
  <section class="card panel"><div class="panel-head"><div><h2>Add customer</h2><p class="muted">Optional for walk-in sales.</p></div></div>
    <form class="form" on:submit|preventDefault={save}>
      <label><span class="label">Name</span><input class="input" bind:value={form.name} required></label>
      <div class="row2"><label><span class="label">Phone</span><input class="input" bind:value={form.phone}></label><label><span class="label">Email</span><input class="input" type="email" bind:value={form.email}></label></div>
      <label><span class="label">Notes</span><input class="input" bind:value={form.notes}></label>
      <div><button class="btn primary">Save customer</button></div>
    </form>
  </section>
  <section class="card panel"><div class="panel-head"><div><h2>Customer list</h2><p class="muted">{customers.length} customers</p></div><div class="searchbox"><input class="input" placeholder="Search..." bind:value={q} on:input={load}></div></div>
    <div class="table-wrap"><table class="table"><thead><tr><th>Name</th><th>Contact</th><th>Orders</th><th>Spend</th></tr></thead><tbody>
      {#each customers as c}<tr><td><strong>{c.name}</strong><div class="muted tiny">{c.notes||''}</div></td><td>{c.phone||c.email||'—'}<div class="muted tiny">{c.email && c.phone ? c.email : ''}</div></td><td>{c.order_count||0}</td><td>{m(c.total_spend||0)}</td></tr>{/each}
      {#if !customers.length}<tr><td colspan="4" class="empty">No customers yet.</td></tr>{/if}
    </tbody></table></div>
  </section>
</div>
<style>
  .eyebrow{font-size:11px;font-weight:700;letter-spacing:.12em;color:#6f7674;margin:0 0 8px}
  .grid2{display:grid;grid-template-columns:420px 1fr;gap:18px}.panel{padding:22px}.panel-head{display:flex;justify-content:space-between;gap:16px;align-items:flex-start;margin-bottom:18px;flex-wrap:wrap}
  .panel-head h2{margin:0;font:700 18px 'Plus Jakarta Sans',sans-serif}.panel-head p{margin:4px 0 0;font-size:13px}.form{display:flex;flex-direction:column;gap:14px}.row2{display:grid;grid-template-columns:1fr 1fr;gap:14px}.searchbox{min-width:220px}
  @media(max-width:1000px){.grid2{grid-template-columns:1fr}}
</style>
