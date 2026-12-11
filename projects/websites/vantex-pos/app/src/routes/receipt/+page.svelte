<script lang="ts">
  import { onMount } from 'svelte'; import { page } from '$app/stores'; import { api, fmtMoney, fmtDate } from '#lib/api';
  let data:any=null; let error=''; let loading=true;
  onMount(async()=>{ try{ const id=$page.url.searchParams.get('id'); const r:any=await api.get('/index.php?action=receipt&id='+encodeURIComponent(id||'')); data=r; } catch(e:any){ error=e.message||'Receipt not found.'; } finally{ loading=false; }});
  function m(v:any){ return fmtMoney(v, data?.store?.currency||'KES'); }
</script>
<div class="page-head no-print"><div><p class="eyebrow">RECEIPT</p><h1>Receipt</h1><p>Sale record and printable receipt.</p></div><div class="actions"><a class="btn" href="/pos/sales">Back to sales</a><button class="btn primary" on:click={()=>window.print()}>Print</button></div></div>
{#if loading}<div class="card empty">Loading receipt...</div>
{:else if error}<div class="card empty">{error}</div>
{:else if data}
<div class="receipt-wrap">
  <div class="receipt card" id="receipt">
    <div class="rhead">
      <div class="rbrand">V</div>
      <div class="rname">{data.store.name}</div>
      <div class="muted tiny">{data.store.address||''}</div>
      <div class="muted tiny">{[data.store.phone,data.store.email].filter(Boolean).join(' · ')}</div>
    </div>
    <div class="rmeta">
      <div><span>Receipt</span><strong>{data.sale.receipt_no}</strong></div>
      <div><span>Date</span><strong>{fmtDate(data.sale.created_at)}</strong></div>
      <div><span>Cashier</span><strong>{data.sale.cashier||'—'}</strong></div>
      <div><span>Status</span><strong class="cap">{data.sale.status}</strong></div>
      {#if data.customer}<div><span>Customer</span><strong>{data.customer.name}</strong></div>{/if}
    </div>
    <table class="ritems"><thead><tr><th>Item</th><th>Qty</th><th>Price</th><th>Total</th></tr></thead><tbody>
      {#each data.items as it}<tr><td><div class="iname">{it.product_name}</div><div class="muted tiny">{it.sku}</div></td><td>{it.quantity}</td><td>{m(it.unit_price)}</td><td>{m(it.line_total)}</td></tr>{/each}
    </tbody></table>
    <div class="rtotals">
      <div><span>Subtotal</span><span>{m(data.sale.subtotal)}</span></div>
      <div><span>Discount</span><span>-{m(data.sale.discount)}</span></div>
      <div><span>Tax</span><span>{m(data.sale.tax)}</span></div>
      <div class="grand"><span>Total</span><span>{m(data.sale.total)}</span></div>
      <div><span>Paid ({String(data.sale.payment_method||'').replace('_',' ')})</span><span>{m(data.sale.amount_paid)}</span></div>
      <div><span>Change</span><span>{m(data.sale.change_due)}</span></div>
      {#if data.sale.payment_reference}<div><span>Reference</span><span>{data.sale.payment_reference}</span></div>{/if}
    </div>
    {#if data.sale.notes}<div class="rnote"><strong>Note:</strong> {data.sale.notes}</div>{/if}
    <div class="rfoot">{data.store.footer}</div>
  </div>
</div>
{/if}
<style>
  .eyebrow{font-size:11px;font-weight:700;letter-spacing:.12em;color:#6f7674;margin:0 0 8px}
  .receipt-wrap{display:flex;justify-content:center}
  .receipt{width:100%;max-width:760px;padding:34px}
  .rhead{text-align:center;padding-bottom:20px;border-bottom:1px dashed #ddd;margin-bottom:18px}
  .rbrand{width:44px;height:44px;border-radius:12px;background:#111;color:#fff;display:grid;place-items:center;font:800 20px 'Plus Jakarta Sans',sans-serif;margin:0 auto 10px}
  .rname{font:800 24px 'Plus Jakarta Sans',sans-serif;letter-spacing:-.02em;margin-bottom:6px}
  .rmeta{display:grid;grid-template-columns:repeat(2,1fr);gap:12px 18px;margin-bottom:20px;font-size:13px}
  .rmeta span{display:block;color:#777;margin-bottom:3px}.rmeta strong{color:#111}.cap{text-transform:capitalize}
  .ritems{width:100%;border-collapse:collapse;font-size:14px;margin:10px 0}
  .ritems th{text-align:left;padding:10px 6px;border-bottom:1px solid #e7e7e4;color:#666;font-size:12px}
  .ritems td{padding:12px 6px;border-bottom:1px solid #f0f0ee;vertical-align:top}
  .iname{font-weight:600;color:#111}
  .rtotals{max-width:340px;margin-left:auto;margin-top:18px}
  .rtotals div{display:flex;justify-content:space-between;padding:7px 0;font-size:14px}
  .rtotals .grand{font-weight:800;font-size:20px;color:#111;border-top:1px solid #e7e7e4;margin-top:8px;padding-top:12px;font-family:'Plus Jakarta Sans',sans-serif}
  .rnote{margin-top:18px;font-size:14px;color:#444}
  .rfoot{margin-top:26px;padding-top:18px;border-top:1px dashed #ddd;text-align:center;color:#666;font-size:14px}
  @media print{ .no-print, :global(.side), :global(.top) {display:none !important;} :global(.content){padding:0 !important;} .receipt{box-shadow:none;border:0;padding:0;max-width:none} }
  @media(max-width:700px){.rmeta{grid-template-columns:1fr}}
</style>
