import { writable } from 'svelte/store';
export type User = { id:number; name:string; username:string; role:'admin'|'manager'|'cashier' };
export type Session = { authenticated:boolean; user:User|null; store?:{name:string; currency:string; tax_rate:number} };
export const session = writable<Session>({ authenticated:false, user:null });
export const loading = writable(false);
export const flash = writable<{type:'success'|'error'|'info'; message:string} | null>(null);
export function notify(type:'success'|'error'|'info', message:string){ flash.set({type,message}); setTimeout(()=>flash.update(f=> (f && f.message===message ? null : f)), 3500); }
