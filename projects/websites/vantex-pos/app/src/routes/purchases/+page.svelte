<script lang="ts">
  import { onMount } from 'svelte'; import { api, fmtMoney, fmtDate } from '#lib/api'; import { notify } from '#lib/store';
  let suppliers:any[]=[]; let purchases:any[]=[]; let products:any[]=[]; let loading=true; let currency='KES';
  let sf:any={name:'',phone:'',email:'',notes:''};
  let pf:any={supplier_id:'',product_id:'',quantity:1,cost_price:'',reference_no:'',notes:''};
  async function load(){ loading=true; try{ const r:any=await api.get('/index.php?action=purchases'); suppliers=r.suppliers||[]; purchases=r.purchases||[]; products=r.products||[]; const me:any=await api.get('/index.php?action=me'); currency=me.store?.currency||currency; } catch(e:any){ notify('error',e.message);} finally{loading=false;} }
  onMount(load);
  async function saveSupplier(){ try{ await api.post('/index.php?action=suppliers',sf); notify('success','Supplier saved.'); sf={name:'',phone:'',email:'',notes:''}; load(); } catch(e:any){ notify('error',e.message);} }
  async function savePurchase(){ try{ await api.post('/index.php?action=purchases',{...pf,supplier_id:Number(pf.supplier_id),product_id:Number(pf.product_id),quantity:Number(pf.quantity),cost_price:Number(pf.cost_price)}); notify('success','Purchase recorded and stock updated.'); pf={supplier_id:'',product_id:'',quantity:1,cost_price:'',reference_no:'',notes:''}; load(); } catch(e:any){ notify('error',e.message);} }
  const m=(v:any)=>fmtMoney(v,currency);
</script>
<div class="page-head"><div><p class="eyebrow">STOCK IN</p><h1>Suppliers & purchases</h1><p>Record supplier deliveries and increase stock.</p></div></div>
<div class="grid2">
  <section class="card panel"><div class="panel-head"><div><h2>Add supplier</h2></div></div>
    <form class="form" on:submit|preventDefault={saveSupplier}>
      <label><span class="label">Supplier name</span><input class="input" bind:value={sf.name} required></label>
      <div class="row2"><label><span class="label">Phone</span><input class="input" bind:value={sf.phone}></label><label><span class="label">Email</span><input class="input" bind:value={sf.email}></label></div>
      <label><span class="label">Notes</span><input class="input" bind:value={sf.notes}></label>
      <div><button class="btn">Save supplier</button></div>
    </form>
    <hr class="sep">
    <div class="panel-head"><div><h2>Record purchase</h2><p class="muted">Creates stock-in and updates quantity.</p></div></div>
    <form class="form" on:submit|preventDefault={savePurchase}>
      <label><span class="label">Supplier</span><select class="input" bind:value={pf.supplier_id} required><option value="">Select supplier</option>{#each suppliers as s}<option value={s.id}>{s.name}</option>{/each}</select></label>
      <label><span class="label">Product</span><select class="input" bind:value={pf.product_id} required><option value="">Select product</option>{#each products as p}<option value={p.id}>{p.name} ({p.quantity})</option>{/each}</select></label>
      <div class="row2"><label><span class="label">Quantity</span><input class="input" type="number" min="1" bind:value={pf.quantity} required></label><label><span class="label">Unit cost</span><input class="input" type="number" min="0" step="0.01" bind:value={pf.cost_price} required></label></div>
      <div class="row2"><label><span class="label">Reference</span><input class="input" bind:value={pf.reference_no}></label><label><span class="label">Notes</span><input class="input" bind:value={pf.notes}></label></div>
      <div><button class="btn primary">Record purchase</button></div>
    </form>
  </section>
  <section class="card panel"><div class="panel-head"><div><h2>Recent purchases</h2></div></div>
    <div class="table-wrap"><table class="table"><thead><tr><th>Date</th><th>Supplier</th><th>Product</th><th>Qty</th><th>Total</th></tr></thead><tbody>
      {#each purchases as p}<tr><td class="muted">{fmtDate(p.created_at)}</td><td>{p.supplier||'—'}</td><td>{p.product||'—'}</td><td>{p.quantity}</td><td>{m(p.total)}</td></tr>{/each}
      {#if !purchases.length}<tr><td colspan="5" class="empty">No purchases yet.</td></tr>{/if}
    </tbody></table></div>
    <div style="margin-top:18px"><div class="panel-head"><div><h2>Suppliers</h2></div></div>
      <div class="table-wrap"><table class="table"><thead><tr><th>Name</th><th>Phone</th><th>Email</th></tr></thead><tbody>
        {#each suppliers as s}<tr><td><strong>{s.name}</strong></td><td>{s.phone||'—'}</td><td>{s.email||'—'}</td></tr>{/each}
        {#if !suppliers.length}<tr><td colspan="3" class="empty">No suppliers yet.</td></tr>{/if}
      </tbody></table></div>
    </div>
  </section>
</div>
<style>
  .eyebrow{font-size:11px;font-weight:700;letter-spacing:.12em;color:#6f7674;margin:0 0 8px}
  .grid2{display:grid;grid-template-columns:440px 1fr;gap:18px}.panel{padding:22px}.panel-head{margin-bottom:16px}.panel-head h2{margin:0;font:700 18px 'Plus Jakarta Sans',sans-serif}.panel-head p{margin:4px 0 0;font-size:13px;color:#6b7270}
  .form{display:flex;flex-direction:column;gap:14px}.row2{display:grid;grid-template-columns:1fr 1fr;gap:14px}.sep{border:0;border-top:1px solid #ececea;margin:20px 0}
  @media(max-width:1000px){.grid2{grid-template-columns:1fr}}
</style>
