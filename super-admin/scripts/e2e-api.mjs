import { spawn } from 'node:child_process'
import path from 'node:path'
import { setTimeout as delay } from 'node:timers/promises'
import { fileURLToPath } from 'node:url'

const backendDir = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../backend')
const apiPort = process.env.E2E_API_PORT ?? '8010'
const vitePort = process.env.E2E_VITE_PORT ?? '5173'
const env = {
  ...process.env,
  DB_DATABASE: 'transportpro_e2e',
  SESSION_DRIVER: 'file',
  SANCTUM_STATEFUL_DOMAINS: `localhost,localhost:${vitePort},127.0.0.1,127.0.0.1:${vitePort}`,
  VITE_PROXY_TARGET: `http://127.0.0.1:${apiPort}`,
}

function run(command, args, cwd) {
  return new Promise((resolve, reject) => {
    const child = spawn(command, args, { cwd, env, stdio: 'inherit', shell: true })
    child.on('exit', (code) => (code === 0 ? resolve() : reject(new Error(`${command} exited ${code}`))))
  })
}

await run('php', ['scripts/create-e2e-database.php'], backendDir)
await run('php', ['artisan', 'migrate:fresh', '--force', '--seed', '--seeder=E2ePlatformSeeder'], backendDir)

const php = spawn('php', ['artisan', 'serve', '--host=127.0.0.1', `--port=${apiPort}`], {
  cwd: backendDir,
  env,
  stdio: 'inherit',
  shell: true,
})
const vite = spawn('npx', ['vite', '--host', '127.0.0.1', '--port', vitePort, '--strictPort'], {
  cwd: process.cwd(),
  env,
  stdio: 'inherit',
  shell: true,
})

async function ready(url) {
  for (let attempt = 0; attempt < 80; attempt += 1) {
    try {
      const response = await fetch(url)
      if (response.status < 500) return
    } catch {
      // server still starting
    }
    await delay(500)
  }
  throw new Error(`Timed out waiting for ${url}`)
}

function stop() {
  php.kill()
  vite.kill()
}

process.on('SIGTERM', () => {
  stop()
  process.exit(0)
})
process.on('SIGINT', () => {
  stop()
  process.exit(0)
})

await ready(`http://127.0.0.1:${apiPort}/api/v1/health`)
await ready(`http://127.0.0.1:${vitePort}/login`)
await new Promise(() => {})
