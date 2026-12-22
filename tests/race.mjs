import { spawn } from 'node:child_process';
import assert from 'node:assert/strict';
const program = process.env.PHP_BINARY || 'php';
const prefix = process.env.PHP_RUNNER ? [process.env.PHP_RUNNER] : [];
async function run(...args) {
  const p = spawn(program, [...prefix, 'tests/concurrent.php', ...args], { stdio: ['ignore', 'pipe', 'inherit'] });
  let text = '';
  for await (const chunk of p.stdout) text += chunk;
  const code = p.exitCode ?? (await new Promise((resolve) => p.once('exit', resolve)));
  assert.equal(code, 0);
  return text.trim();
}
const version = await run('version');
assert.match(version, /^[0-9]+$/);
const start = String(Date.now() / 1000 + 3);
const results = await Promise.all([run(version, start, 'first'), run(version, start, 'second')]);
assert.deepEqual(results.sort(), ['conflict', 'saved']);
console.log('PASS two independent PHP processes submit the same lesson version');
