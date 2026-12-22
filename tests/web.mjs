// Run against a loopback test server with disposable fixture accounts.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
const base = new URL(process.env.TEST_URL || 'http://127.0.0.1:8081');
if (base.hostname !== '127.0.0.1') throw Error('Use an isolated loopback test server.');
const password = process.env.TEST_PASSWORD;
if (!password) throw Error('Set TEST_PASSWORD for the disposable fixture accounts.');
const cookies = new Map();
async function request(page, body) {
  const headers = { Cookie: [...cookies].map(([k, v]) => k + '=' + v).join('; ') };
  const response = await fetch(new URL(page, base), {
    method: body ? 'POST' : 'GET',
    headers,
    body,
    redirect: 'manual',
  });
  for (const entry of response.headers.getSetCookie()) {
    const pair = entry.split(';')[0];
    const i = pair.indexOf('=');
    cookies.set(pair.slice(0, i), pair.slice(i + 1));
  }
  return response;
}
function token(html) {
  const value = html.match(/name="csrf" value="([a-f0-9]+)"/)?.[1];
  assert.ok(value, 'CSRF form token');
  return value;
}
async function form(page, action, extra = {}) {
  const html = await (await request(page)).text();
  return request(page, new URLSearchParams({ action, csrf: token(html), ...extra }));
}
function redirect(r, p) {
  assert.equal(r.status, 303);
  assert.equal(new URL(r.headers.get('location'), base).searchParams.get('p'), p);
}
redirect(await request('/?p=students'), 'login');
assert.equal((await request('/?p=login', new URLSearchParams({ action: 'login' }))).status, 422);
for (const lang of ['en', 'mn']) {
  redirect(await form('/?p=preferences', 'prefs', { lang, theme: 'dark', back: 'preferences' }), 'preferences');
  const html = await (await request('/?p=login')).text();
  assert.ok(html.includes('lang="' + lang + '"'));
  assert.ok(html.includes('data-theme="dark"'));
}
assert.equal(
  (await form('/?p=login', 'login', { identity: 'teacher1', password: 'wrong-test-input' })).status,
  422,
);
redirect(await form('/?p=login', 'login', { identity: 'teacher1', password }), 'dashboard');
assert.equal((await request('/?p=users')).status, 403);
assert.equal((await request('/?p=settings')).status, 403);
for (const page of [
  'dashboard',
  'attendance',
  'students',
  'groups',
  'subjects',
  'assignments',
  'reports',
  'analytics',
  'notifications',
  'profile',
  'preferences',
])
  assert.equal((await request('/?p=' + page)).status, 200, page);
const data = await (await request('/?p=students')).text();
assert.ok(data.includes('Demo Student'));
assert.ok(!data.includes('DEMO00011<'));
for (const [type, magic] of [
  ['xlsx', 'PK'],
  ['pdf', '%PDF'],
]) {
  const r = await request('/?p=' + type + '&group_id=1');
  assert.equal(r.status, 200);
  assert.equal(
    Buffer.from(await r.arrayBuffer())
      .subarray(0, magic.length)
      .toString(),
    magic,
  );
}
redirect(await form('/?p=profile', 'logout'), 'login');
redirect(await form('/?p=login', 'login', { identity: 'testadmin@example.invalid', password }), 'dashboard');
for (const page of [
  'users',
  'teachers',
  'groups',
  'subjects',
  'semesters',
  'academic_years',
  'assignments',
  'students',
  'settings',
  'import',
  'audit',
  'logins',
  'backups',
])
  assert.equal((await request('/?p=' + page)).status, 200, page);
const file = await request('/?p=template&entity=groups');
assert.equal(file.status, 200);
if (process.env.TEST_WORKBOOK) {
  const html = await (await request('/?p=import')).text();
  const upload = new FormData();
  upload.set('csrf', token(html));
  upload.set('action', 'preview');
  upload.set('entity', 'groups');
  upload.set('workbook', new Blob([readFileSync(process.env.TEST_WORKBOOK)]), 'groups.xlsx');
  redirect(await request('/?p=import', upload), 'import');
  redirect(await form('/?p=import', 'confirm_import'), 'import');
}
redirect(await form('/?p=profile', 'logout'), 'login');
redirect(await request('/?p=reports'), 'login');
console.log(
  'PASS HTTP login, logout, CSRF, language, theme, teacher scope, admin forms, imports and report downloads',
);
