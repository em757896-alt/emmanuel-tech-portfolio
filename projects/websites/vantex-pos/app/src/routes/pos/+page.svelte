<script lang="ts">
  import { onMount } from 'svelte';
  import { api, fmtMoney } from '#lib/api';
  import { notify } from '#lib/store';
  import { Search, Trash2, Plus, Minus, CheckCircle2 } from 'lucide-svelte';

  let products:any[]=[]; let categories:any[]=[]; let customers:any[]=[]; let store:any={currency:'KES',tax_rate:16};
  let q=''; let cart:any[]=[]; let discount=0; let paid=0; let method='cash'; let reference=''; let customer_id:any=''; let note=''; let loading=true; let submitting=false; let done:any=null;

  onMount(async()=>{ await load(); });
  async function load(){ loading=true; try{ const r:any=await api.get('/index.php?action=pos_context'); products=r.products||[]; categories=r.categories||[]; customers=r.customers||[]; store=r.store||store; } catch(e:any){ notify('error', e.message||'Failed to load POS.'); } finally{ loading=false; } }
  $: currency = store.currency||'KES';
  $: taxRate = Number(store.tax_rate||0);
  $: filtered = products.filter(p=>{ const s=(p.name+' '+p.sku+' '+(p.barcode||'')+' '+(p.category||'')).toLowerCase(); return !q || s.includes(q.toLowerCase()); });
  function add(p:any){ if(Number(p.quantity)<=0) return; const ex=cart.find(i=>i.id===p.id); if(ex){ if(ex.qty>=Number(p.quantity)){notify('error','Stock limit reached.'); return;} ex.qty++; cart=[...cart]; } else { cart=[...cart,{id:p.id,name:p.name,sku:p.sku,price:Number(p.selling_price),qty:1,stock:Number(p.quantity)}]; } }
  function inc(i:any){ if(i.qty>=i.stock){notify('error','Stock limit reached.'); return;} i.qty++; cart=[...cart]; }
  function dec(i:any){ i.qty--; cart=cart.filter(x=>x.qty>0); }
  function clear(){ cart=[]; discount=0; paid=0; reference=''; note=''; customer_id=''; }
  $: subtotal = cart.reduce((s,i)=>s + (i.price*i.qty),0);
  $: tax = Math.max(0,(subtotal - Number(discount||0)) * (taxRate/100));
  $: total = Math.max(0, subtotal - Number(discount||0) + tax);
  $: change = Math.max(0, Number(paid||0) - total);
  $: due = Math.max(0, total - Number(paid||0));

  async function complete(){
    if(!cart.length) return notify('error','Add at least one product.');
    if(Number(paid)+0.0001 < total) return notify('error','Amount received is less than total due.');
    submitting=true;
    try{
      const r:any = await api.post('/index.php?action=checkout',{cart:cart.map(i=>({id:i.id,qty:i.qty})),discount:Number(discount||0),amount_paid:Number(paid||0),payment_method:method,payment_reference:reference,customer_id:customer_id?Number(customer_id):null,sale_note:note});
      done=r; notify('success','Sale completed. Receipt '+r.receipt_no); clear(); await load();
    } catch(e:any){ notify('error', e.message||'Checkout failed.'); }
    finally{ submitting=false; }
  }
  function money(v:any){ return fmtMoney(v,currency); }
</script>

<div class="page-head">
  <div><p class="eyebrow">CHECKOUT</p><h1>Point of Sale</h1><p>Build a cart, take payment, and issue a receipt.</p></div>
  <div class="actions">{#if done}<a class="btn" href={`$/pos/receipt?id=${done.sale_id}`}>View receipt {done.receipt_no}</a>{/if}</div>
</div>

{#if loading}<div class="empty card">Loading POS...</div>
{:else}
<div class="pos">
  <section class="card catalog">
    <div class="catalog-head">
      <div><h2>Products</h2><p class="muted">Select items to add to the current sale</p></div>
      <div class="search"><Search size={16}/><input bind:value={q} placeholder="Search name, SKU, barcode"></div>
    </div>
    <div class="grid">
      {#each filtered as p}
        <button class="tile" class:oos={Number(p.quantity)<=0} on:click={()=>add(p)}>
          <div class="tile-top"><span class="sku">{p.sku}</span>
            {#if Number(p.quantity)<=0}<span class="pill bad">Out of stock</span>
            {:else if Number(p.quantity)<=Number(p.reorder_level)}<span class="pill warn">Low</span>{/if}
          </div>
          <div class="name">{p.name}</div>
          <div class="tile-bottom"><strong>{money(p.selling_price)}</strong><span class="muted tiny">{p.quantity} available</span></div>
        </button>
      {/each}
      {#if !filtered.length}<div class="empty">No products found.</div>{/if}
    </div>
  </section>

  <aside class="card ticket">
    <div class="ticket-head"><div><h2>Current sale</h2><p class="muted">Review items before charging</p></div><button class="btn ghost sm" on:click={clear}><Trash2 size={15}/> Clear</button></div>
    <div class="lines">
      {#each cart as item}
        <div class="line">
          <div class="line-main"><div class="line-name">{item.name}</div><div class="muted tiny">{item.sku} · {money(item.price)}</div></div>
          <div class="qty"><button on:click={()=>dec(item)}><Minus size={14}/></button><span>{item.qty}</span><button on:click={()=>inc(item)}><Plus size={14}/></button></div>
          <div class="line-total">{money(item.price*item.qty)}</div>
        </div>
      {/each}
      {#if !cart.length}<div class="empty cart-empty">No items added yet.</div>{/if}
    </div>

    <div class="fields">
      <label><span class="label">Customer</span>
        <select class="input" bind:value={customer_id}><option value="">Walk-in customer</option>{#each customers as c}<option value={c.id}>{c.name}{c.phone ? ' ('+c.phone+')' : ''}</option>{/each}</select>
      </label>
      <div class="row2">
        <label><span class="label">Discount ({currency})</span><input class="input" type="number" min="0" step="0.01" bind:value={discount}></label>
        <label><span class="label">Tax rate (%)</span><input class="input" type="number" value={taxRate} readonly></label>
      </div>
      <label><span class="label">Payment method</span>
        <select class="input" bind:value={method}><option value="cash">Cash</option><option value="mobile_money">M-Pesa / Mobile money</option><option value="card">Card</option><option value="bank_transfer">Bank transfer</option><option value="other">Other</option></select>
      </label>
      <label><span class="label">Payment reference (optional)</span><input class="input" bind:value={reference} placeholder="M-Pesa code / card ref"></label>
      <label><span class="label">Amount received ({currency})</span><input class="input" type="number" min="0" step="0.01" bind:value={paid}></label>
      <label><span class="label">Sale note (optional)</span><input class="input" bind:value={note} maxlength="255" placeholder="Note for this sale"></label>
    </div>

    <div class="totals">
      <div class="trow"><span>Subtotal</span><span>{money(subtotal)}</span></div>
      <div class="trow"><span>Discount</span><span>-{money(discount||0)}</span></div>
      <div class="trow"><span>Tax</span><span>{money(tax)}</span></div>
      <div class="trow grand"><span>Total</span><span>{money(total)}</span></div>
    </div>
    <div class="change" class:ok={paid>=total && total>0} class:warn={paid<total && total>0}>
      {#if total<=0}<span>Enter items to begin.</span>
      {:else if paid>=total}<span><CheckCircle2 size={15}/> Change due: {money(change)}</span>
      {:else}<span>Amount due: {money(due)}</span>{/if}
    </div>
    <button class="btn primary full charge" on:click={complete} disabled={submitting || !cart.length}>{submitting?'Processing…':'Charge '+money(total)}</button>
    <p class="muted tiny note">Stock is validated server-side in a database transaction.</p>
  </aside>
</div>
{/if}

<style>
  .eyebrow{font-size:11px;font-weight:700;letter-spacing:.12em;color:#6f7674;margin:0 0 8px}
  .pos{display:grid;grid-template-columns:minmax(0,1.8fr) minmax(360px,.95fr);gap:18px;align-items:start}
  .catalog{padding:22px}
  .catalog-head{display:flex;justify-content:space-between;gap:16px;align-items:flex-start;margin-bottom:18px;flex-wrap:wrap}
  .catalog-head h2,.ticket-head h2{margin:0;font:700 18px 'Plus Jakarta Sans',sans-serif}.catalog-head p,.ticket-head p{margin:4px 0 0;font-size:13px}
  .search{display:flex;align-items:center;gap:10px;border:1px solid #deddD8;border-radius:10px;padding:0 12px;background:#fff;min-width:260px}
  .search input{border:0;outline:none;padding:12px 0;width:100%;font:inherit;font-size:14px;background:transparent}
  .grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:14px}
  .tile{background:#fff;border:1px solid #e7e7e4;border-radius:14px;padding:16px;text-align:left;cursor:pointer;min-height:136px;display:flex;flex-direction:column;transition:.16s}
  .tile:hover{border-color:#bbb;transform:translateY(-1px);box-shadow:0 10px 24px rgba(0,0,0,.05)}
  .tile.oos{opacity:.55}
  .tile-top{display:flex;justify-content:space-between;gap:8px;align-items:flex-start;margin-bottom:10px}
  .sku{font-size:11px;color:#7a8280;font-weight:600}
  .name{font-size:14px;font-weight:700;line-height:1.35;color:#111;margin-bottom:14px}
  .tile-bottom{margin-top:auto;display:flex;justify-content:space-between;gap:10px;align-items:flex-end}
  .tile-bottom strong{font-size:16px;color:#111}
  .ticket{padding:22px;position:sticky;top:92px}
  .ticket-head{display:flex;justify-content:space-between;gap:12px;align-items:flex-start;margin-bottom:14px}
  .lines{max-height:300px;overflow:auto;margin-bottom:14px;padding-right:4px}
  .line{display:grid;grid-template-columns:1fr auto auto;gap:10px;align-items:center;padding:12px 0;border-bottom:1px solid #efefec}
  .line-name{font-size:14px;font-weight:600;color:#111;margin-bottom:2px}
  .qty{display:inline-flex;align-items:center;gap:8px;border:1px solid #e7e7e4;border-radius:8px;padding:3px}
  .qty button{width:28px;height:28px;border:0;background:#f5f5f3;border-radius:6px;cursor:pointer;display:grid;place-items:center;color:#111}
  .qty span{min-width:18px;text-align:center;font-size:13px;font-weight:600}
  .line-total{font-weight:700;font-size:14px;min-width:72px;text-align:right}
  .fields{display:flex;flex-direction:column;gap:12px;margin-bottom:14px}
  .row2{display:grid;grid-template-columns:1fr 1fr;gap:12px}
  .totals{border-top:1px solid #e7e7e4;padding-top:14px;margin:4px 0 12px}
  .trow{display:flex;justify-content:space-between;padding:6px 0;font-size:14px;color:#444}
  .trow.grand{font-size:20px;font-weight:800;color:#111;border-top:1px dashed #e5e5e2;margin-top:8px;padding-top:12px;font-family:'Plus Jakarta Sans',sans-serif}
  .change{margin:0 0 14px;font-size:14px;font-weight:600;color:#666;min-height:20px}
  .change.ok{color:#1f7a57}.change.warn{color:#b06310}
  .charge{width:100%;justify-content:center;padding:15px 18px;font-size:16px}
  .note{margin-top:12px;text-align:center}
  .cart-empty{padding:28px 10px}
  @media (max-width:1100px){.pos{grid-template-columns:1fr}.ticket{position:static}}
</style>
