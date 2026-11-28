// Static server for a built Super Admin, proxying /api and /sanctum to the isolated PHP server only.
// The upstream is a constant on purpose: nothing in the environment can point it at another API.
import { createReadStream, existsSync, statSync } from 'node:fs'
import { createServer, request } from 'node:http'
import { extname, join, normalize, resolve, sep } from 'node:path'

const HOST = '127.0.0.1'
const WEB_PORT = 4187
const API_PORT = 8047
const dist = resolve(process.argv[2] ?? '')
if (!existsSync(join(dist, 'index.html'))) {
  console.error('ISOLATION GUARD: pass the directory of a built Super Admin')
  process.exit(97)
}
const types = { '.html': 'text/html; charset=utf-8', '.js': 'text/javascript', '.css': 'text/css', '.svg': 'image/svg+xml', '.png': 'image/png', '.woff': 'font/woff', '.woff2': 'font/woff2', '.json': 'application/json', '.ico': 'image/x-icon' }

createServer((incoming, outgoing) => {
  if (!incoming.url?.startsWith('/') || incoming.headers.host !== `${HOST}:${WEB_PORT}`) {
    outgoing.writeHead(421).end('ISOLATION GUARD: unexpected target')
    return
  }
  const { pathname } = new URL(incoming.url, `http://${HOST}:${WEB_PORT}`)
  if (pathname.startsWith('/api/') || pathname.startsWith('/sanctum/') || pathname === '/__isolation') {
    const upstream = request({ host: HOST, port: API_PORT, method: incoming.method, path: incoming.url, headers: incoming.headers }, (response) => {
      console.log(`${incoming.method} ${incoming.url} -> ${HOST}:${API_PORT} ${response.statusCode}`)
      outgoing.writeHead(response.statusCode ?? 502, response.headers)
      response.pipe(outgoing)
    })
    upstream.on('error', (error) => outgoing.writeHead(502).end(error.message))
    incoming.pipe(upstream)
    return
  }
  const candidate = normalize(join(dist, pathname))
  const file = candidate.startsWith(dist + sep) && existsSync(candidate) && statSync(candidate).isFile() ? candidate : join(dist, 'index.html')
  outgoing.writeHead(200, { 'Content-Type': types[extname(file)] ?? 'application/octet-stream' })
  createReadStream(file).pipe(outgoing)
}).listen(WEB_PORT, HOST, () => console.log(`web ${HOST}:${WEB_PORT} -> api ${HOST}:${API_PORT}`))
