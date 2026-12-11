<script lang="ts">
  import '../app.css';
  import { onMount } from 'svelte';
  import { page } from '$app/stores';
  import { goto } from '$app/navigation';
  import { api } from '#lib/api';
  import { session, flash } from '#lib/store';
  import { LayoutDashboard, ShoppingCart, Package, ReceiptText, Users, Truck, Wallet, BarChart3, Settings, LogOut, Menu, X, Store } from 'lucide-svelte';

  let ready = false;
  let mobileOpen = false;
  const nav = [
    { href: '/', label: 'Overview', icon: LayoutDashboard },
    { href: '/pos', label: 'Point of Sale', icon: ShoppingCart },
    { href: '/products', label: 'Products', icon: Package },
    { href: '/sales', label: 'Sales', icon: ReceiptText },
    { href: '/customers', label: 'Customers', icon: Users },
    { href: '/purchases', label: 'Purchases', icon: Truck },
    { href: '/expenses', label: 'Expenses', icon: Wallet },
    { href: '/reports', label: 'Reports', icon: BarChart3 },
    { href: '/settings', label: 'Settings', icon: Settings },
  ];

  onMount(async () => {
    try {
      const me:any = await api.get('/index.php?action=me');
      session.set({ authenticated: !!me.authenticated, user: me.user, store: me.store });
      if (!me.authenticated && !$page.url.pathname.startsWith('/login')) await goto(`$/pos/login`);
      if (me.authenticated && $page.url.pathname.startsWith('/login')) await goto(`$/pos/`);
      if (me.authenticated && me.schema_ready === false) { /* dashboard/login will show message */ }
    } catch (e) {
      if (!$page.url.pathname.startsWith('/login')) await goto(`$/pos/login`);
    } finally { ready = true; }
  });

  async function logout() {
    try { await api.post('/index.php?action=logout', {}); } catch {}
    session.set({ authenticated:false, user:null });
    goto(`$/pos/login`);
  }

  $: path = $page.url.pathname;
  $: isLogin = path.startsWith('/login');
  $: title = nav.find(n => n.href === path)?.label || (path.startsWith('/receipt') ? 'Receipt' : 'VANTEX POS');
</script>

<svelte:head>
  <title>{title} | VANTEX POS</title>
</svelte:head>

{#if !ready}
  <div class="boot"><div class="boot-mark">V</div><div class="boot-name">VANTEX</div></div>
{:else if isLogin}
  <slot />
{:else}
  <div class="shell">
    <aside class="side" class:open={mobileOpen}>
      <div class="side-top">
        <div class="brand">
          <div class="mark">V</div>
          <div><div class="brand-name">VANTEX</div><div class="brand-sub">Point of Sale</div></div>
        </div>
        <button class="mobile-close" on:click={() => mobileOpen=false}><X size={18}/></button>
      </div>
      <div class="nav-label">WORKSPACE</div>
      <nav class="snav">
        {#each nav as n}
          <a href={n.href} class:active={path===n.href || (n.href!=='/' && path.startsWith(n.href))} on:click={() => mobileOpen=false}>
            <svelte:component this={n.icon} size={18} />
            <span>{n.label}</span>
          </a>
        {/each}
      </nav>
      <div class="side-foot">
        <div class="store-name">{$session.store?.name || 'VANTEX Demo Store'}</div>
        <div class="muted tiny">{$session.store?.currency || 'KES'} · {($session.user?.role || 'staff')}</div>
      </div>
    </aside>
    <div class="main">
      <header class="top">
        <div class="top-left">
          <button class="hamburger" on:click={() => mobileOpen=!mobileOpen}><Menu size={20}/></button>
          <div>
            <div class="top-kicker">VANTEX POS</div>
            <div class="top-title">{title}</div>
          </div>
        </div>
        <div class="top-right">
          <div class="top-date">{new Date().toLocaleDateString(undefined,{weekday:'short',day:'2-digit',month:'short',year:'numeric'})}</div>
          <div class="userbox">
            <div class="avatar">{($session.user?.name||'U').slice(0,1).toUpperCase()}</div>
            <div class="umeta"><strong>{$session.user?.name || 'User'}</strong><span>{($session.user?.role||'').replace('_',' ')}</span></div>
            <button class="btn ghost sm" on:click={logout}><LogOut size={15}/> <span class="hide-sm">Sign out</span></button>
          </div>
        </div>
      </header>
      <main class="content">
        {#if $flash}
          <div class="flash {$flash.type}">{$flash.message}</div>
        {/if}
        <slot />
      </main>
    </div>
    {#if mobileOpen}<button class="overlay" on:click={() => mobileOpen=false} aria-label="Close menu"></button>{/if}
  </div>
{/if}

<style>
  .boot{min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:14px;background:#fafaf8}
  .boot-mark{width:56px;height:56px;border-radius:16px;background:#111;color:#fff;display:grid;place-items:center;font:800 28px 'Plus Jakarta Sans',sans-serif}
  .boot-name{font:800 20px 'Plus Jakarta Sans',sans-serif;letter-spacing:.12em}
  .shell{display:flex;min-height:100vh;background:#fafaf8}
  .side{width:260px;background:#fff;border-right:1px solid #eaeae7;padding:22px 16px;display:flex;flex-direction:column;position:sticky;top:0;height:100vh;z-index:40}
  .side-top{display:flex;justify-content:space-between;align-items:flex-start}
  .brand{display:flex;gap:12px;align-items:center;padding:4px 6px 20px;border-bottom:1px solid #ececea;margin-bottom:10px;width:100%}
  .mark{width:42px;height:42px;border-radius:12px;background:#111;color:#fff;display:grid;place-items:center;font:800 20px 'Plus Jakarta Sans',sans-serif}
  .brand-name{font:800 18px 'Plus Jakarta Sans',sans-serif;letter-spacing:.05em;color:#111}
  .brand-sub{font-size:12px;color:#6f7674;margin-top:2px}
  .nav-label{padding:14px 12px 8px;font-size:11px;font-weight:700;letter-spacing:.1em;color:#8a918f}
  .snav{display:flex;flex-direction:column;gap:2px}
  .snav a{display:flex;align-items:center;gap:12px;padding:11px 12px;border-radius:10px;color:#4d5553;font-size:14px;font-weight:500;transition:.15s}
  .snav a:hover{background:#f6f6f4;color:#111}
  .snav a.active{background:#f1f1ee;color:#111;font-weight:600}
  .side-foot{margin-top:auto;padding:18px 10px 0;border-top:1px solid #ececea}
  .store-name{font-size:14px;font-weight:600;color:#222}
  .main{flex:1;min-width:0;display:flex;flex-direction:column}
  .top{height:74px;background:rgba(250,250,248,.86);backdrop-filter:blur(10px);border-bottom:1px solid #eaeae7;display:flex;align-items:center;justify-content:space-between;padding:0 28px;position:sticky;top:0;z-index:20}
  .top-left{display:flex;align-items:center;gap:14px}
  .top-kicker{font-size:11px;color:#7a8280;font-weight:600;letter-spacing:.04em}
  .top-title{font-size:15px;font-weight:700;font-family:'Plus Jakarta Sans',sans-serif;color:#111}
  .top-right{display:flex;align-items:center;gap:18px}
  .top-date{font-size:13px;color:#6f7674}
  .userbox{display:flex;align-items:center;gap:10px}
  .avatar{width:36px;height:36px;border-radius:10px;background:#f0f0ee;color:#111;display:grid;place-items:center;font-weight:700;font-size:14px}
  .umeta strong{display:block;font-size:13px;color:#111} .umeta span{display:block;font-size:12px;color:#777;text-transform:capitalize}
  .content{padding:30px;max-width:1680px;width:100%}
  .flash{padding:14px 16px;border-radius:12px;margin-bottom:18px;font-size:14px;font-weight:500}
  .flash.success{background:#eef8f3;color:#1f6f54;border:1px solid #d8ece3}
  .flash.error{background:#fff3f2;color:#c14a3f;border:1px solid #f4ddda}
  .flash.info{background:#f6f6f4;color:#333;border:1px solid #e7e7e4}
  .hamburger,.mobile-close{display:none;background:none;border:0;padding:8px;border-radius:8px;color:#333;cursor:pointer}
  .overlay{display:none}
  @media (max-width: 980px){
    .side{position:fixed;left:0;top:0;bottom:0;transform:translateX(-105%);transition:transform .2s ease;box-shadow:none}
    .side.open{transform:translateX(0);box-shadow:0 20px 50px rgba(0,0,0,.12)}
    .hamburger,.mobile-close{display:inline-grid;place-items:center}
    .overlay{display:block;position:fixed;inset:0;background:rgba(0,0,0,.2);border:0;z-index:30}
    .content{padding:20px}
    .top{padding:0 16px}
    .top-date,.hide-sm{display:none}
  }
</style>
