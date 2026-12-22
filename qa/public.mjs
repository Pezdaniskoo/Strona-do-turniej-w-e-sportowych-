// Run only on the isolated staging network.
import assert from 'node:assert/strict'
import { randomBytes, randomInt } from 'node:crypto'
import { request } from 'node:http'

const host = 'stage.arena.invalid'
const ip = '192.0.2.' + randomInt(1, 255)
const cookies = new Map()

async function check(path, expected = 200, body, { origin = 'https://' + host, csrf = true, forwarded } = {}) {
  const headers = {
    Host: host, Origin: origin, Accept: 'application/json',
    'X-Forwarded-Proto': 'https', 'CF-Connecting-IP': ip,
    ...forwarded,
    Cookie: [...cookies].map(([key, value]) => key + '=' + value).join('; '),
  }
  const method = body === undefined ? 'GET' : 'POST'
  let bytes
  if (body !== undefined) {
    if (csrf) {
      assert.ok(cookies.has('XSRF-TOKEN'), 'Missing CSRF cookie')
      headers['X-XSRF-TOKEN'] = decodeURIComponent(cookies.get('XSRF-TOKEN'))
    }
    const form = body instanceof FormData
    const payload = new Response(form ? body : JSON.stringify(body))
    bytes = Buffer.from(await payload.arrayBuffer())
    headers['Content-Type'] = form ? payload.headers.get('content-type') : 'application/json'
    headers['Content-Length'] = bytes.length
  }
  const res = await new Promise((resolve, reject) => {
    const req = request({ hostname: 'web', port: 8080, path, method, headers }, resolve)
    req.setTimeout(12000, () => req.destroy(new Error('Timeout ' + path)))
    req.on('error', reject).end(bytes)
  })
  const chunks = []
  for await (const chunk of res) chunks.push(chunk)
  assert.ok([expected].flat().includes(res.statusCode), `${method} ${path} expected ${expected}, got ${res.statusCode}`)
  for (const header of res.headers['set-cookie'] || []) {
    const [key, ...value] = header.split(';')[0].split('=')
    cookies.set(key, value.join('='))
  }
  const data = Buffer.concat(chunks)
  return { headers: res.headers, data, json: () => JSON.parse(data) }
}

await check('/', 404, undefined, { forwarded: { Host: 'different.invalid' } })
await check('/', 403, undefined, { forwarded: { 'CF-Connecting-IP': '' } })
const http = await check('/', 308, undefined, { forwarded: { 'X-Forwarded-Proto': 'http' } })
assert.equal(http.headers.location, 'https://' + host + '/')
const home = await check('/')
assert.match(home.data.toString(), /id="app"/)
assert.match(home.headers['content-security-policy'], /frame-ancestors 'none'/)
for (const [, path] of home.data.toString().matchAll(/(?:src|href)="(\/assets\/[^"]+)"/g)) {
  const asset = await check(path)
  assert.match(asset.headers['content-type'], /javascript|css/)
}
assert.equal((await check('/api/auth/config')).json().discord_enabled, false)
assert.match(home.headers['strict-transport-security'] || '', /max-age=[1-9]\d*/i)
assert.equal(home.headers['x-content-type-options'], 'nosniff')
for (const path of ['/docs', '/docs/api', '/docs/api.json', '/api/admin', '/.env', '/storage/hidden', '/index.php']) {
  await check(path, [403, 404])
}

const updates = async () => (await check('/api/updates')).json()
const initial = await updates()
assert.ok(Number.isSafeInteger(initial.revision) && Number.isSafeInteger(initial.activity))
const catalog = (await check('/api/catalog')).json()
assert.equal(catalog.revision, initial.revision)
assert.ok(catalog.games.length && Array.isArray(catalog.teams) && Array.isArray(catalog.competitions))

await check('/sanctum/csrf-cookie', 204)
await check('/api/register', 403, {}, { origin: 'https://other.invalid' })
await check('/api/register', [419, 403], {}, { csrf: false })
const name = 'QA' + randomBytes(6).toString('hex')
const password = 'Aa9!' + randomBytes(18).toString('base64url')
const registration = await check('/api/register', 201, {
  name, email: name.toLowerCase() + '@arena.test', password, password_confirmation: password,
})
const session = registration.headers['set-cookie']?.find(cookie => !cookie.startsWith('XSRF-TOKEN='))
assert.match(session, /^__Host-arena_session=/)
assert.match(session, /;\s*samesite=lax/i)
assert.ok(/;\s*secure\b/i.test(session) && /;\s*httponly\b/i.test(session), 'Insecure session cookie')
const { user } = (await check('/api/user')).json()
assert.equal(user.id, registration.json().user.id)
assert.equal(user.is_admin, false)

const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', 'base64')
const form = new FormData()
form.set('name', name)
form.set('tag', name.slice(0, 7))
form.set('game_id', catalog.games[0].id)
form.set('logo', new Blob([png, 'arena-qa-marker'], { type: 'image/png' }), 'logo.png')
const { team } = (await check('/api/teams', 201, form)).json()
assert.equal(team.captain_id, user.id)
const logo = await check('/api/teams/' + team.id + '/logo')
assert.match(logo.headers['content-type'], /^image\/png/)
assert.ok(logo.data.subarray(0, 8).equals(png.subarray(0, 8)))
assert.ok(!logo.data.includes('arena-qa-marker'), 'Original PNG trailer was retained')
const before = await updates()
assert.ok(before.revision > initial.revision)
await check('/api/follows/teams/' + team.id, 204, {})
const after = await updates()
assert.equal(after.revision, before.revision)
assert.ok(after.activity > before.activity)
assert.ok((await check('/api/community')).json().following.teams.includes(team.id))
await check('/api/logout', 204, {})
await check('/api/user', 401)
for (let i = 0; i < 5; i++) await check('/api/login', 422, { email: name + '@arena.test', password: 'bad-password' })
await check('/api/login', 429, { email: name + '@arena.test', password: 'bad-password' })
console.log('Public staging checks passed.')
