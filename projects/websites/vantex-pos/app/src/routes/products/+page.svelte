<script lang="ts">
  import { onMount } from 'svelte'; import { api, fmtMoney } from '#lib/api'; import { notify } from '#lib/store';
  let products:any[]=[]; let categories:any[]=[]; let loading=true; let q=''; let form:any={id:0,name:'',sku:'',barcode:'',category_id:'',cost_price:'',selling_price:'',quantity:0,reorder_level:5,unit:'pcs'};
  let editing=false; let stockPid=''; let stockDelta=''; let stockNote=''; let catName=''; let storeCurrency='KES';
  async function load(){ loading=true; try{ const r:any=await api.get('/index.php?action=products'+(q?'&q='+encodeURIComponent(q):'')); products=r.products||[]; categories=r.categories||[]; const me:any=await api.get('/index.php?action=me'); storeCurrency=me.store?.currency||storeCurrency; } catch(e:any){ notify('error',e.message);} finally{loading=false;} }
  onMount(load);
  function edit(p:any){ editing=true; form={id:p.id,name:p.name,sku:p.sku,barcode:p.barcode||'',category_id:p.category_id||'',cost_price:p.cost_price,selling_price:p.selling_price,quantity:p.quantity,reorder_level:p.reorder_level,unit:p.unit||'pcs'}; window.scrollTo({top:0,behavior:'smooth'}); }
  function reset(){ editing=false; form={id:0,name:'',sku:'',barcode:'',category_id:'',cost_price:'',selling_price:'',quantity:0,reorder_level:5,unit:'pcs'}; }
  async function save(){ try{ const payload={...form, category_id: form.category_id?Number(form.category_id):null, cost_price:Number(form.cost_price), selling_price:Number(form.selling_price), quantity:Number(form.quantity), reorder_level:Number(form.reorder_level)}; if(form.id) await api.put('/index.php?action=products',payload); else await api.post('/index.php?action=products',payload); notify('success', form.id?'Product updated.':'Product created.'); reset(); await load(); } catch(e:any){ notify('error',e.message);} }
  async function addCategory(){ if(!catName.trim()) return; try{ await api.post('/index.php?action=category_save',{name:catName}); catName=''; notify('success','Category saved.'); load(); } catch(e:any){ notify('error',e.message);} }
  async function adjust(){ try{ await api.post('/index.php?action=stock_adjust',{product_id:Number(stockPid),quantity_change:Number(stockDelta),notes:stockNote}); notify('success','Stock adjusted.'); stockPid=''; stockDelta=''; stockNote=''; load(); } catch(e:any){ notify('error',e.message);} }
  const m=(v:any)=>fmtMoney(v,storeCurrency);
</script>
<div class="page-head"><div><p class="eyebrow">CATALOGUE</p><h1>Products & inventory</h1><p>Manage products, pricing and stock levels.</p></div></div>
<div class="grid2">
  <section class="card panel">
    <div class="panel-head"><div><h2>{editing?'Edit product':'Add product'}</h2><p class="muted">Details used in checkout and reports.</p></div>{#if editing}<button class="btn ghost sm" on:click={reset}>Cancel edit</button>{/if}</div>
    <form class="form" on:submit|preventDefault={save}>
      <div class="row2"><label><span class="label">Product name</span><input class="input" bind:value={form.name} required></label><label><span class="label">SKU</span><input class="input" bind:value={form.sku} required></label></div>
      <div class="row2"><label><span class="label">Barcode</span><input class="input" bind:value={form.barcode}></label><label><span class="label">Category</span><select class="input" bind:value={form.category_id}><option value="">Uncategorised</option>{#each categories as c}<option value={c.id}>{c.name}</option>{/each}</select></label></div>
      <div class="row2"><label><span class="label">Cost price</span><input class="input" type="number" min="0" step="0.01" bind:value={form.cost_price}></label><label><span class="label">Selling price</span><input class="input" type="number" min="0" step="0.01" bind:value={form.selling_price} required></label></div>
      <div class="row3"><label><span class="label">Quantity</span><input class="input" type="number" min="0" bind:value={form.quantity}></label><label><span class="label">Reorder level</span><input class="input" type="number" min="0" bind:value={form.reorder_level}></label><label><span class="label">Unit</span><input class="input" bind:value={form.unit}></label></div>
      <div><button class="btn primary">{editing?'Update product':'Save product'}</button></div>
    </form>
    <hr class="sep">
    <div class="row2 addcat"><label><span class="label">New category</span><input class="input" bind:value={catName} placeholder="Category name"></label><div class="catbtn"><button class="btn" type="button" on:click={addCategory}>Add category</button></div></div>
  </section>
  <section class="card panel">
    <div class="panel-head"><div><h2>Stock adjustment</h2><p class="muted">Record damage, corrections or stock counts.</p></div></div>
    <form class="form" on:submit|preventDefault={adjust}>
      <label><span class="label">Product</span><select class="input" bind:value={stockPid} required><option value="">Select product</option>{#each products as p}<option value={p.id}>{p.name} ({p.quantity})</option>{/each}</select></label>
      <div class="row2"><label><span class="label">Quantity change (+/-)</span><input class="input" type="number" bind:value={stockDelta} required></label><label><span class="label">Note</span><input class="input" bind:value={stockNote} placeholder="Reason"></label></div>
      <div><button class="btn">Apply adjustment</button></div>
    </form>
  </section>
</div>
<section class="card panel" style="margin-top:18px">
  <div class="panel-head"><div><h2>Product list</h2><p class="muted">{products.length} products</p></div><div class="searchbox"><input class="input" placeholder="Search products..." bind:value={q} on:input={load}></div></div>
  <div class="table-wrap"><table class="table"><thead><tr><th>Product</th><th>Category</th><th>Price</th><th>Stock</th><th>Status</th><th></th></tr></thead><tbody>
    {#each products as p}<tr><td><strong>{p.name}</strong><div class="muted tiny">{p.sku}{p.barcode?' · '+p.barcode:''}</div></td><td>{p.category||'—'}</td><td>{m(p.selling_price)}</td><td>{p.quantity}</td><td><span class="pill {Number(p.quantity)<=0?'bad':Number(p.quantity)<=Number(p.reorder_level)?'warn':'good'}">{Number(p.quantity)<=0?'Out':Number(p.quantity)<=Number(p.reorder_level)?'Low':'OK'}</span></td><td><button class="btn ghost sm" on:click={()=>edit(p)}>Edit</button></td></tr>{/each}
    {#if !products.length}<tr><td colspan="6" class="empty">No products found.</td></tr>{/if}
  </tbody></table></div>
</section>
<style>
  .eyebrow{font-size:11px;font-weight:700;letter-spacing:.12em;color:#6f7674;margin:0 0 8px}
  .grid2{display:grid;grid-template-columns:1.6fr 1fr;gap:18px}
  .panel{padding:22px}.panel-head{display:flex;justify-content:space-between;gap:16px;align-items:flex-start;margin-bottom:18px;flex-wrap:wrap}
  .panel-head h2{margin:0;font:700 18px 'Plus Jakarta Sans',sans-serif}.panel-head p{margin:4px 0 0;font-size:13px}
  .form{display:flex;flex-direction:column;gap:14px}.row2{display:grid;grid-template-columns:1fr 1fr;gap:14px}.row3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:14px}
  .sep{border:0;border-top:1px solid #ececea;margin:18px 0}.addcat{align-items:end}.catbtn{display:flex;align-items:flex-end}
  .searchbox{min-width:260px}
  @media(max-width:1000px){.grid2{grid-template-columns:1fr}.row3{grid-template-columns:1fr}}
  @media(max-width:700px){.row2{grid-template-columns:1fr}}
</style>
