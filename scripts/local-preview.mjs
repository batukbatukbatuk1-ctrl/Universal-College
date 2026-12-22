import { spawn } from 'node:child_process';
import { access, readFile } from 'node:fs/promises';
import { createServer } from 'node:http';
import { connect, isIPv4 } from 'node:net';
import { networkInterfaces } from 'node:os';
import path from 'node:path';
import { setTimeout as delay } from 'node:timers/promises';
import { pathToFileURL } from 'node:url';

const [project, runtime, mode, preferredAddress] = process.argv.slice(2);
const port = 8080;
function privateIPv4(address) {
  if (!isIPv4(address)) return false;
  const [first, second] = address.split('.').map(Number);
  return first === 10 || (first === 172 && second >= 16 && second <= 31) || (first === 192 && second === 168);
}

function lanAddress() {
  const interfaces = networkInterfaces();
  const addressesOn = (entries) => entries.flatMap(([, addresses]) =>
    addresses.filter(({ address, internal }) => !internal && privateIPv4(address)).map(({ address }) => address),
  );
  const all = addressesOn(Object.entries(interfaces));
  if (preferredAddress) {
    if (!all.includes(preferredAddress)) throw new Error('Use the private IPv4 address assigned to this computer.');
    return preferredAddress;
  }
  const wifi = addressesOn(Object.entries(interfaces).filter(([name]) => /wi-?fi|wireless|wlan/i.test(name)));
  const choices = [...new Set(wifi.length ? wifi : all)];
  if (choices.length !== 1) throw new Error('Specify the Wi-Fi IPv4 address: scripts\\start-local.cmd --lan <IPv4>');
  return choices[0];
}

if (mode && mode !== '--lan') throw new Error('Supported option: --lan [Wi-Fi IPv4]');
const listenHost = mode === '--lan' ? lanAddress() : '127.0.0.1';
const address = `http://${listenHost}:${port}`;

function portOpen(port) {
  return new Promise((resolve) => {
    const socket = connect(port, '127.0.0.1');
    const finish = (open) => {
      socket.destroy();
      resolve(open);
    };
    socket.setTimeout(1000);
    socket.once('connect', () => finish(true));
    socket.once('error', () => finish(false));
    socket.once('timeout', () => finish(false));
  });
}

if (await portOpen(port)) {
  throw new Error('Port 8080 is already in use. Stop the previous web server and try again.');
}

await access(path.join(project, 'vendor', 'autoload.php'));
const packageUrl = (name) =>
  pathToFileURL(path.join(runtime, 'check', 'node_modules', '@php-wasm', name, 'index.js')).href;
const { PHP, PHPRequestHandler } = await import(packageUrl('universal'));
const { loadNodeRuntime, withNetworking, createNodeFsMountHandler } = await import(packageUrl('node'));

const config = JSON.parse(await readFile(path.join(runtime, 'mysql8-test.json'), 'utf8'));
if (config.APP_ENV !== 'test' || config.DB_HOST !== '127.0.0.1' ||
    Number(config.DB_PORT) !== 43317 || !config.DB_DATABASE?.endsWith('_test')) {
  throw new Error('The preview requires the isolated local demo database.');
}

async function startDatabase() {
  const mysql = path.join(runtime, 'mysql-8.4.11-winx64');
  const database = path.join(runtime, 'mysql8data');
  await access(database);
  const child = spawn(path.join(mysql, 'bin', 'mysqld.exe'), [
    '--no-defaults', `--basedir=${mysql}`, `--datadir=${database}`,
    '--bind-address=127.0.0.1', '--mysqlx=0', '--port=43317',
    `--log-error=${path.join(runtime, 'preview-mysql.log')}`,
  ], { detached: true, stdio: 'ignore', windowsHide: true });
  await new Promise((resolve, reject) => {
    child.once('spawn', resolve);
    child.once('error', reject);
  });
  child.unref();
  let ready = false;
  for (let attempt = 0; attempt < 20 && !ready; attempt++) {
    await delay(500);
    ready = await portOpen(43317);
  }
  if (!ready) throw new Error('MySQL did not start. See preview-mysql.log in the local demo runtime.');
}

let databaseStartup;
async function ensureDatabase() {
  if (await portOpen(43317)) return;
  databaseStartup ??= startDatabase().finally(() => { databaseStartup = undefined; });
  await databaseStartup;
}

await ensureDatabase();

const php = new PHP(await loadNodeRuntime('8.4', {
  emscriptenOptions: await withNetworking({
    processId: 1,
    ENV: {
      APP_ENV: 'test',
      APP_URL: address,
      DB_HOST: config.DB_HOST,
      DB_PORT: config.DB_PORT,
      DB_DATABASE: config.DB_DATABASE,
      DB_USERNAME: config.DB_USERNAME,
      DB_PASSWORD: config.DB_PASSWORD,
    },
  }),
}));
php.mkdir('/uc');
await php.mount('/uc', createNodeFsMountHandler(project));
const handler = new PHPRequestHandler({
  php,
  documentRoot: '/uc/public',
  absoluteUrl: address,
  cookieStore: false,
});

const login = await handler.request({ url: '/?p=login', method: 'GET' });
if (login.httpStatusCode !== 200) {
  throw new Error('The demo login could not load. Check the database connection and preview-mysql.log.');
}

const server = createServer(async (request, response) => {
  try {
    const chunks = [];
    let size = 0;
    for await (const chunk of request) {
      size += chunk.length;
      if (size > 4 * 1024 * 1024) {
        response.writeHead(413).end();
        return;
      }
      chunks.push(chunk);
    }
    // Reopen the local database if it stopped while this terminal was running.
    const route = new URL(request.url, address).pathname;
    if (route === '/' || route === '/index.php') {
      try {
        await ensureDatabase();
      } catch (error) {
        console.error(error.message);
        response.writeHead(503, { 'Content-Type': 'text/plain; charset=utf-8', 'Cache-Control': 'no-store' });
        response.end('Өгөгдлийн санг асааж чадсангүй. VS Code-ийн терминал дахь мэдээллийг шалгана уу.');
        return;
      }
    }
    const result = await handler.request({
      url: request.url,
      method: request.method,
      headers: request.headers,
      body: chunks.length ? Buffer.concat(chunks) : undefined,
    });
    response.writeHead(result.httpStatusCode, result.headers);
    response.end(result.bytes);
  } catch (error) {
    console.error(error.message);
    if (!response.headersSent) response.writeHead(500);
    response.end();
  }
});

// Binding checks whether the Wi-Fi port is free without waiting on a TCP probe.
server.once('error', (error) => {
  if (error.code === 'EADDRINUSE') {
    console.error(`Порт ${port} ашиглагдаж байна. Өмнө асаасан веб серверээ зогсоогоод дахин ажиллуулна уу.`);
  } else {
    console.error(`Веб серверийг ${address} дээр асааж чадсангүй. ${error.message}`);
  }
  process.exit(1);
});
server.listen(port, listenHost, () => {
  console.log(`Ирц бүртгэл: ${address}/?p=login`);
  console.log('Веб серверийг зогсоох: Ctrl+C');
});
process.on('SIGINT', () => server.close(() => process.exit(0)));
