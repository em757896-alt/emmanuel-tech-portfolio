<script lang="ts">
  import { onMount } from 'svelte'; import { api } from '#lib/api'; import { notify, session } from '#lib/store';
  let store:any={name:'',phone:'',email:'',address:'',currency:'KES',tax_rate:16,receipt_footer:''};
  let users:any[]=[]; let f:any={name:'',username:'',role:'cashier',password:''}; let loading=true;
  $: isManager = ['admin','manager'].includes(String($session.user?.role||'').toLowerCase());
  async function load(){ loading=true; try{ const r:any=await api.get('/index.php?action=settings'); store=r.store||store; users=r.users||[]; } catch(e:any){ notify('error',e.message);} finally{loading=false;} }
  onMount(load);
  async function saveStore(){ try{ await api.post('/index.php?action=settings',{...store,tax_rate:Number(store.tax_rate)}); notify('success','Settings saved.'); } catch(e:any){ notify('error',e.message);} }
  async function createUser(){ try{ await api.post('/index.php?action=users',f); notify('success','User created.'); f={name:'',username:'',role:'cashier',password:''}; load(); } catch(e:any){ notify('error',e.message);} }
  async function toggle(u:any){ try{ await api.post('/index.php?action=user_toggle',{user_id:u.id,is_active:u.is_active?0:1}); notify('success','User updated.'); load(); } catch(e:any){ notify('error',e.message);} }
</script>
<div class="page-head"><div><p class="eyebrow">WORKSPACE</p><h1>Settings</h1><p>Store details, receipt settings and team access.</p></div></div>
{#if loading}<div class="card empty">Loading settings...</div>
{:else}
<div class="grid2">
  <section class="card panel"><div class="panel-head"><div><h2>Store settings</h2><p class="muted">Shown on receipts and workspace.</p></div></div>
    <form class="form" on:submit|preventDefault={saveStore}>
      <label><span class="label">Store name</span><input class="input" bind:value={store.name} required></label>
      <div class="row2"><label><span class="label">Phone</span><input class="input" bind:value={store.phone}></label><label><span class="label">Email</span><input class="input" bind:value={store.email}></label></div>
      <label><span class="label">Address</span><input class="input" bind:value={store.address}></label>
      <div class="row2"><label><span class="label">Currency</span><input class="input" bind:value={store.currency} maxlength="10"></label><label><span class="label">Tax rate (%)</span><input class="input" type="number" min="0" step="0.01" bind:value={store.tax_rate}></label></div>
      <label><span class="label">Receipt footer</span><input class="input" bind:value={store.receipt_footer} maxlength="255"></label>
      <div><button class="btn primary" disabled={!isManager}>Save settings</button></div>
      {#if !isManager}<p class="muted tiny">Only admin/manager can change store settings.</p>{/if}
    </form>
  </section>
  <section class="card panel"><div class="panel-head"><div><h2>Team & access</h2><p class="muted">Manage staff accounts and roles.</p></div></div>
    {#if isManager}
    <form class="form" on:submit|preventDefault={createUser}>
      <label><span class="label">Full name</span><input class="input" bind:value={f.name} required></label>
      <div class="row2"><label><span class="label">Username</span><input class="input" bind:value={f.username} required></label>
        <label><span class="label">Role</span><select class="input" bind:value={f.role}><option value="cashier">Cashier</option><option value="manager">Manager</option><option value="admin">Admin</option></select></label></div>
      <label><span class="label">Temporary password</span><input class="input" type="password" bind:value={f.password} required minlength="8"></label>
      <div><button class="btn primary">Create user</button></div>
    </form>
    <hr class="sep">
    {/if}
    <div class="table-wrap"><table class="table"><thead><tr><th>User</th><th>Role</th><th>Status</th><th></th></tr></thead><tbody>
      {#each users as u}<tr><td><strong>{u.name}</strong><div class="muted tiny">@{u.username}</div></td><td class="cap">{u.role}</td><td><span class="pill {u.is_active?'good':'bad'}">{u.is_active?'Active':'Disabled'}</span></td><td>{#if isManager && u.id !== $session.user?.id}<button class="btn ghost sm" on:click={()=>toggle(u)}>{u.is_active?'Disable':'Enable'}</button>{/if}</td></tr>{/each}
    </tbody></table></div>
  </section>
</div>
{/if}
<style>
  .eyebrow{font-size:11px;font-weight:700;letter-spacing:.12em;color:#6f7674;margin:0 0 8px}
  .grid2{display:grid;grid-template-columns:1fr 1fr;gap:18px}.panel{padding:22px}.panel-head{margin-bottom:16px}.panel-head h2{margin:0;font:700 18px 'Plus Jakarta Sans',sans-serif}.panel-head p{margin:4px 0 0;font-size:13px;color:#6b7270}
  .form{display:flex;flex-direction:column;gap:14px}.row2{display:grid;grid-template-columns:1fr 1fr;gap:14px}.sep{border:0;border-top:1px solid #ececea;margin:20px 0}.cap{text-transform:capitalize}
  @media(max-width:1000px){.grid2{grid-template-columns:1fr}}
</style>
