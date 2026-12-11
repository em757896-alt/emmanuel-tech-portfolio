<script lang="ts">
  import { api } from '#lib/api';
  import { session, notify } from '#lib/store';
  import { goto } from '$app/navigation';
  let username=''; let password=''; let loading=false; let error='';
  async function submit(){
    error=''; loading=true;
    try{
      const r:any = await api.post('/index.php?action=login',{username,password});
      session.update(s=>({...s, authenticated:true, user:r.user}));
      notify('success','Welcome back.');
      await goto(`$/pos/`);
    } catch(e:any){ error = e.message || 'Sign in failed.'; }
    finally{ loading=false; }
  }
</script>

<div class="auth">
  <div class="auth-left">
    <div class="brandline"><div class="mark">V</div><div class="word">VANTEX</div></div>
    <p class="eyebrow">POINT OF SALE</p>
    <h1>The modern POS for<br/>growing businesses.</h1>
    <p class="lead">Sell faster, track inventory in real time, and understand your business with a clean workspace built for everyday retail operations.</p>
    <div class="points">
      <div class="point"><span></span>Fast checkout and receipts</div>
      <div class="point"><span></span>Live inventory and stock control</div>
      <div class="point"><span></span>Sales reports and staff access</div>
    </div>
    <div class="visual card">
      <div class="visual-top"><span class="dot"></span><span class="dot"></span><span class="dot"></span><span class="visual-title">VANTEX Overview</span></div>
      <div class="visual-stats">
        <div><div class="vk">Gross sales</div><div class="vv">KES 84,250</div></div>
        <div><div class="vk">Transactions</div><div class="vv">128</div></div>
        <div><div class="vk">Items sold</div><div class="vv">342</div></div>
      </div>
      <div class="visual-bars">
        <div style="height:35%"></div><div style="height:55%"></div><div style="height:42%"></div><div style="height:72%"></div><div style="height:58%"></div><div style="height:84%"></div><div style="height:66%"></div><div style="height:90%"></div>
      </div>
    </div>
  </div>
  <div class="auth-right">
    <div class="form-card card">
      <p class="eyebrow">SECURE SIGN IN</p>
      <h2>Welcome back</h2>
      <p class="muted sub">Sign in to your VANTEX workspace.</p>
      {#if error}<div class="alert-error">{error}</div>{/if}
      <form on:submit|preventDefault={submit} class="form">
        <label><span class="label">Username</span><input class="input" bind:value={username} autocomplete="username" required placeholder="Enter your username"></label>
        <label><span class="label">Password</span><input class="input" type="password" bind:value={password} autocomplete="current-password" required placeholder="Enter your password"></label>
        <button class="btn primary full" disabled={loading}>{loading ? 'Signing in…' : 'Sign in'}</button>
      </form>
      <p class="tiny muted foot">Protected workspace. Authorized staff only.</p>
    </div>
  </div>
</div>

<style>
  .auth{min-height:100vh;display:grid;grid-template-columns:1.1fr .9fr;background:#fafaf8}
  .auth-left{padding:56px 64px;display:flex;flex-direction:column;justify-content:center;border-right:1px solid #ececea;background:linear-gradient(180deg,#fcfcfa 0%,#f5f5f2 100%)}
  .brandline{display:flex;align-items:center;gap:14px;margin-bottom:34px}
  .mark{width:48px;height:48px;border-radius:14px;background:#111;color:#fff;display:grid;place-items:center;font:800 24px 'Plus Jakarta Sans',sans-serif}
  .word{font:800 24px 'Plus Jakarta Sans',sans-serif;letter-spacing:.1em;color:#111}
  .eyebrow{font-size:11px;font-weight:700;letter-spacing:.14em;color:#666;margin:0 0 14px}
  h1{font:800 46px/1.08 'Plus Jakarta Sans',Inter,sans-serif;letter-spacing:-.04em;margin:0;color:#111;max-width:680px}
  .lead{margin:20px 0 28px;color:#5f6765;font-size:16px;line-height:1.75;max-width:560px}
  .points{display:flex;flex-direction:column;gap:12px;margin-bottom:34px}
  .point{display:flex;align-items:center;gap:12px;color:#333;font-size:14px}
  .point span{width:7px;height:7px;border-radius:99px;background:#111;flex:0 0 7px}
  .visual{max-width:620px;padding:20px;background:#fff}
  .visual-top{display:flex;align-items:center;gap:7px;padding-bottom:16px;border-bottom:1px solid #efefec;margin-bottom:18px}
  .dot{width:8px;height:8px;border-radius:99px;background:#ddd}
  .visual-title{margin-left:8px;font-size:12px;color:#777;font-weight:600}
  .visual-stats{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-bottom:22px}
  .vk{font-size:12px;color:#777;margin-bottom:6px}.vv{font:700 24px 'Plus Jakarta Sans',sans-serif;color:#111;letter-spacing:-.02em}
  .visual-bars{height:160px;display:flex;align-items:flex-end;gap:10px;padding:10px 0}
  .visual-bars div{flex:1;background:linear-gradient(180deg,#2d2f2e,#bdbdb8);border-radius:8px 8px 2px 2px;min-height:20px}
  .auth-right{padding:40px;display:flex;align-items:center;justify-content:center}
  .form-card{width:100%;max-width:460px;padding:36px}
  .form-card h2{font:800 30px 'Plus Jakarta Sans',sans-serif;letter-spacing:-.03em;margin:0;color:#111}
  .sub{margin:8px 0 24px;font-size:14px}
  .form{display:flex;flex-direction:column;gap:16px}
  .full{width:100%;justify-content:center;padding:14px 18px;font-size:15px;margin-top:6px}
  .alert-error{background:#fff3f2;color:#c14a3f;border:1px solid #f4ddda;padding:12px 14px;border-radius:10px;font-size:14px;margin-bottom:16px}
  .foot{margin-top:18px;text-align:center}
  @media (max-width: 980px){.auth{grid-template-columns:1fr}.auth-left{padding:36px 24px;border-right:0;border-bottom:1px solid #ececea}.auth-right{padding:24px}h1{font-size:36px}.visual{display:none}}
</style>
