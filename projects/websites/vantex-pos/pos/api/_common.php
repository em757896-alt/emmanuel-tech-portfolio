<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
function json_input(): array {
  $raw = file_get_contents('php://input');
  if (!$raw) return [];
  $d = json_decode($raw, true);
  return is_array($d) ? $d : [];
}
function respond($data=null, int $status=200): never { http_response_code($status); echo json_encode($data, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE); exit; }
function fail(string $message, int $status=400, array $extra=[]): never { respond(['ok'=>false,'error'=>$message] + $extra, $status); }
function ok($data=[]): never { respond(['ok'=>true] + (is_array($data)?$data:['data'=>$data])); }
function require_auth(): array { $u=user(); if(!$u) fail('Authentication required.',401); return $u; }
function require_api_role(array $roles): array { $u=require_auth(); if(!in_array($u['role'],$roles,true)) fail('Permission denied.',403); return $u; }
function body_csrf(): void {
  // For SPA same-origin cookie auth, require custom header + same-origin session.
  $hdr = $_SERVER['HTTP_X_VANTEX_REQUESTED'] ?? '';
  if ($hdr !== '1') fail('Invalid request.', 419);
}
function ensure_schema(PDO $pdo): void {
  $need=['users','products','sales','sale_items','categories','store_settings'];
  foreach($need as $t){ if(!table_exists($pdo,$t)) fail('Database schema is missing. Import pos/schema.sql in phpMyAdmin, then refresh.',503,['code'=>'schema_missing']); }
}
function pagination(): array { $page=max(1,(int)($_GET['page_num']??1)); $per=min(100,max(1,(int)($_GET['per']??25))); return [$per, ($page-1)*$per, $page]; }
function strv($v, int $max=255): string { $s=trim((string)$v); if(strlen($s)>$max) $s=substr($s,0,$max); return $s; }
function numv($v): float { return (float)$v; }
function intv($v): int { return (int)$v; }
