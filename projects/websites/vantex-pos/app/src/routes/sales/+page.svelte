<script lang="ts">
  import { onMount } from 'svelte'; import { api, fmtMoney, fmtDate } from '#lib/api'; import { notify } from '#lib/store';
  let sales:any[]=[]; let q=''; let loading=true; let currency='KES'; let voidId:number|null=null; let reason='';
  async function load(){ loading=true; try{ const r:any=await api.get('/index.php?action=sales'+(q?'&q='+encodeURIComponent(q):'')); sales=r.sales||[]; const me:any=await api.get('/index.php?action=me'); currency=me.store?.currency||currency; } catch(e:any){ notify('error',e.message);} finally{loading=false;} }
  onMount(load);
  async function doVoid(){ if(!voidId||!reason.trim()) return notify('error','Reason is required.'); try{ await api.post('/index.php?action=sale_void',{sale_id:voidId,reason}); notify('success','Sale voided and stock restored.'); voidId=null; reason=''; load(); } catch(e:any){ notify('error',e.message);} }
  const m=(v:any)=>fmtMoney(v,currency);
</script>
<div class="page-head"><div><p class="eyebrow">TRANSACTIONS</p><h1>Sales</h1><p>Review transactions, receipts and voids.</p></div></div>
<section class="card panel">
  <div class="panel-head"><div><h2>Sales history</h2><p class="muted">Latest transactions</p></div><div class="searchbox"><input class="input" placeholder="Search receipt or cashier..." bind:value={q} on:input={load}></div></div>
  <div class="table-wrap"><table class="table"><thead><tr><th>Receipt</th><th>Date</th><th>Cashier</th><th>Method</th><th>Total</th><th>Status</th><th></th></tr></thead><tbody>
    {#each sales as s}<tr>
      <td><a class="rlink" href={`$/pos/receipt?id=${s.id}`}>{s.receipt_no}</a></td><td class="muted">{fmtDate(s.created_at)}</td><td>{s.cashier||'—'}</td><td class="cap">{String(s.payment_method||'').replace('_',' ')}</td><td><strong>{m(s.total)}</strong></td>
      <td><span class="pill {s.status==='completed'?'good':'warn'}">{s.status}</span></td>
      <td>{#if s.status==='completed'}<button class="btn ghost sm" on:click={()=>{voidId=s.id;reason='';}}>Void</button>{/if}</td>
    </tr>{/each}
    {#if !sales.length}<tr><td colspan="7" class="empty">No sales found.</td></tr>{/if}
  </tbody></table></div>
</section>
{#if voidId}
<div class="modal-bg" role="button" tabindex="0" on:click|self={()=>voidId=null} on:keydown={(e)=>e.key==='Escape'&&(voidId=null)}><div class="modal card"><h3>Void sale</h3><p class="muted">This restores stock and marks the sale as voided.</p><label><span class="label">Reason</span><input class="input" bind:value={reason} placeholder="Reason for void"></label><div class="mact"><button class="btn" on:click={()=>voidId=null}>Cancel</button><button class="btn primary" on:click={doVoid}>Confirm void</button></div></div></div>
{/if}
<style>
  .eyebrow{font-size:11px;font-weight:700;letter-spacing:.12em;color:#6f7674;margin:0 0 8px}
  .panel{padding:22px}.panel-head{display:flex;justify-content:space-between;gap:16px;align-items:flex-start;margin-bottom:18px;flex-wrap:wrap}
  .panel-head h2{margin:0;font:700 18px 'Plus Jakarta Sans',sans-serif}.panel-head p{margin:4px 0 0;font-size:13px}
  .searchbox{min-width:280px}.rlink{color:#111;font-weight:600;text-decoration:underline;text-underline-offset:3px}.cap{text-transform:capitalize}
  .modal-bg{position:fixed;inset:0;background:rgba(17,19,18,.28);display:grid;place-items:center;padding:20px;z-index:60}
  .modal{max-width:460px;width:100%;padding:24px}.modal h3{margin:0 0 6px;font:700 22px 'Plus Jakarta Sans',sans-serif}.modal p{margin:0 0 16px;font-size:14px}
  .mact{display:flex;gap:10px;justify-content:flex-end;margin-top:16px}
</style>
