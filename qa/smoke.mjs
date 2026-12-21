// Run with Node 22+ against the disposable arena-check project only.
import assert from 'node:assert/strict'
import { execFileSync } from 'node:child_process'
import { setTimeout as sleep } from 'node:timers/promises'

const address = '127.0.0.1:8799'
const base = 'http://' + address
const run = Date.now().toString(36)
const password = 'ArenaSmoke!' + run
const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', 'base64')

function compose(...args) {
  return execFileSync('docker', ['compose', '--env-file', '.env.example', '-p', 'arena-check', ...args], {
    cwd: new URL('../', import.meta.url), encoding: 'utf8', env: { ...process.env, APP_PORT: '8799' },
  }).trim()
}

function session() {
  const cookies = new Map()
  const cookie = () => [...cookies].map(([key, value]) => key + '=' + value).join('; ')
  async function request(method, path, status, body, retry = true) {
    const headers = { Accept: 'application/json', 'Accept-Language': 'en', Cookie: cookie() }
    if (cookies.has('XSRF-TOKEN')) headers['X-XSRF-TOKEN'] = decodeURIComponent(cookies.get('XSRF-TOKEN'))
    if (body && !(body instanceof FormData)) {
      headers['Content-Type'] = 'application/json'
      body = JSON.stringify(body)
    }

    const res = await fetch(base + path, { method, headers, body, redirect: 'error', signal: AbortSignal.timeout(12000) })
    for (const header of res.headers.getSetCookie()) {
      const [key, ...value] = header.split(';')[0].split('=')
      cookies.set(key, value.join('='))
    }
    // Consecutive runs can reach the shared authentication rate limit.
    if (res.status === 429 && retry && ['/api/register', '/api/login'].includes(path)) {
      await res.body.cancel()
      await sleep((Number(res.headers.get('retry-after') || 60) + 1) * 1000)
      return request(method, path, status, JSON.parse(body), false)
    }
    if (res.status !== status) {
      assert.fail(method + ' ' + path + ' expected ' + status + ', got ' + res.status + ' ' + (await res.text()).slice(0, 400))
    }
    if (status === 204) return
    if (res.headers.get('content-type')?.startsWith('image/png')) return Buffer.from(await res.arrayBuffer())
    return res.json()
  }
  return {
    get: (path, status = 200) => request('GET', path, status),
    post: (path, body, status = 204) => request('POST', path, status, body),
    patch: (path, body) => request('PATCH', path, 204, body),
    delete: (path, status = 204) => request('DELETE', path, status),
    events: () => fetch(base + '/api/events', {
      headers: { Accept: 'text/event-stream', Cookie: cookie() }, redirect: 'error', signal: AbortSignal.timeout(8000),
    }),
  }
}

async function register(role) {
  const client = session()
  await client.get('/sanctum/csrf-cookie', 204)
  const { user } = await client.post('/api/register', {
    name: 'QA ' + role, email: role + '.' + run + '@arena.test', password, password_confirmation: password,
  }, 201)
  assert.equal(user.is_admin, false)
  return { ...client, ...user }
}

function upload(fields, fileField) {
  const form = new FormData()
  for (const [key, value] of Object.entries(fields)) form.set(key, value)
  if (fileField) form.set(fileField, new Blob([png], { type: 'image/png' }), fileField + '.png')
  return form
}

async function createTeam(captain, name, tag) {
  const body = upload({ name: name + ' ' + run, tag, game_id: 'cs2' }, 'logo')
  const { team } = await captain.post('/api/teams', body, 201)
  assert.equal(team.captain_id, captain.id)
  assert.deepEqual(await session().get('/api/teams/' + team.id + '/logo'), png)
  return team.id
}

async function checkEvents(revision, mutate) {
  const response = await guest.events()
  assert.equal(response.status, 200)
  assert.match(response.headers.get('content-type'), /^text\/event-stream/)
  let buffer = ''
  let initial = true
  for await (const chunk of response.body.pipeThrough(new TextDecoderStream())) {
    const frames = (buffer + chunk).split(/\r?\n\r?\n/)
    buffer = frames.pop()
    for (const frame of frames) {
      if (/^event: *activity$/m.test(frame)) continue
      const data = frame.match(/^data: *(\d+)$/m)
      if (!data) continue
      if (!initial) {
        assert.ok(Number(data[1]) > revision)
        return
      }
      assert.equal(Number(data[1]), revision)
      initial = false
      await mutate()
    }
  }
  assert.fail('Event stream ended before the update')
}

assert.equal(compose('port', 'web', '80'), address, 'Expected arena-check on ' + address)
console.log('Smoke run', run, 'admin.' + run + '@arena.test')
const admin = await register('admin')
const host = await register('host')
const alpha = await register('alpha')
const bravo = await register('bravo')
const player = await register('player')
const guest = await register('guest')
compose('exec', '-T', 'backend', 'php', 'artisan', 'arena:admin', admin.email)
assert.equal((await admin.get('/api/user')).user.is_admin, true)
await host.get('/api/admin', 403)

const a = await createTeam(alpha, 'Alpha', 'ALP')
const b = await createTeam(bravo, 'Bravo', 'BRV')
const catalog = () => guest.get('/api/catalog')
const team = (data, id) => data.teams.find(t => t.id === id)
const competition = (data, id) => data.competitions.find(c => c.id === id)
const alphaPath = '/api/teams/' + a
const profile = { name: 'Alpha Squad ' + run, tag: 'alp2', game_id: 'cs2' }
const before = await catalog()
assert.equal(team(before, -1).demo, true)
assert.equal(competition(before, -1).demo, true)
await alpha.post('/api/teams/-1', profile, 404)
await guest.post(alphaPath, profile, 403)
await alpha.post(alphaPath, upload({ ...profile, remove_logo: '1' }))
const edited = team(await catalog(), a)
assert.deepEqual([edited.name, edited.tag, edited.logo_url], [profile.name, 'ALP2', null])
await guest.get(alphaPath + '/logo', 404)
await alpha.post(alphaPath, upload(profile, 'logo'))
const replacement = team(await catalog(), a).logo_url
assert.notEqual(replacement, team(before, a).logo_url)
assert.deepEqual(await guest.get(replacement), png)

async function joinAlpha(member) {
  await alpha.post(alphaPath + '/invitations', { email: member.email })
  const [invite] = (await member.get('/api/community')).invitations
  assert.equal(invite.team_id, a)
  const accept = '/api/invitations/' + invite.id + '/accept'
  if (member === player) await guest.post(accept, null, 404)
  await member.post(accept)
}
await joinAlpha(player)
await alpha.delete(alphaPath + '/members/' + alpha.id, 403)
for (const actor of [alpha, guest]) {
  await joinAlpha(guest)
  await actor.delete(alphaPath + '/members/' + guest.id)
  assert.ok(!team(await catalog(), a).roster.some(member => member.id === guest.id))
}
const roster = await catalog()
assert.ok(team(roster, a).roster.some(member => member.id === player.id))
await guest.post('/api/follows/teams/' + a)
assert.equal((await catalog()).revision, roster.revision)
console.log('Passed accounts, team editing, logo replacement, invitations, removal, leaving and private follows')

const now = Date.now()
const date = seconds => new Date(now + seconds * 1000).toISOString()
async function open(format) {
  const { id } = await host.post('/api/competitions', {
    name: 'QA ' + format + ' ' + run, format, game_id: 'cs2', min_teams: 2, max_teams: 4,
    registration_starts_at: date(-60), registration_ends_at: date(7), starts_at: date(format === 'cup' ? 7 : 8),
    win_points: 5, draw_points: 2, loss_points: 1,
  }, 201)
  const path = '/api/competitions/' + id + '/registrations'
  await alpha.post(path, { team_id: a })
  await bravo.post(path, { team_id: b })
  return id
}
const league = await open('league')
const cup = await open('cup')
await host.post('/api/competitions/' + league + '/start', null, 409)
const cupPath = '/api/competitions/' + cup
const cupEntries = cupPath + '/registrations'
const extension = { registration_ends_at: date(8) }
await guest.post(cupPath + '/extend', extension, 403)
await host.post(cupPath + '/extend', extension)
await host.post(cupPath + '/extend', extension, 422)
const extended = competition(await catalog(), cup)
assert.equal(Date.parse(extended.registration_ends_at), Math.floor((now + 8000) / 1000) * 1000)
assert.equal(extended.starts_at, extended.registration_ends_at)
await alpha.post(alphaPath, { ...profile, game_id: 'lol' }, 422)
await admin.delete(cupEntries + '/' + b)
const alphaAdmin = '/api/admin/teams/' + a
await admin.patch(alphaAdmin, { is_blocked: true })
await bravo.post(cupEntries, { team_id: b })
const { registrations } = await admin.get('/api/admin')
assert.equal(registrations.filter(r => [league, cup].includes(r.competition_id)).length, 4)
await guest.post('/api/follows/competitions/' + league)
assert.deepEqual((await guest.get('/api/community')).following, { teams: [a], competitions: [league] })
await guest.delete('/api/follows/teams/' + a)
assert.deepEqual((await guest.get('/api/community')).following.teams, [])

await sleep(Math.max(0, now + 8100 - Date.now()))
await host.post(cupPath + '/start', null, 409)
await admin.patch(alphaAdmin, { is_blocked: false })
for (const id of [league, cup]) await host.post('/api/competitions/' + id + '/start')
await host.post(cupPath + '/extend', { registration_ends_at: date(60) }, 409)
const live = await catalog()
function matchPath(id) {
  assert.equal(competition(live, id).status, 'live')
  const matches = live.matches.filter(m => m.competition_id === id)
  assert.equal(matches.length, 1)
  const [match] = matches
  assert.deepEqual([match.team_a_id, match.team_b_id, match.status], [a, b, 'scheduled'])
  assert.equal(Date.parse(match.scheduled_at), Math.floor((now + 8000) / 1000) * 1000)
  return '/api/matches/' + match.id
}
const game = matchPath(league)
const final = matchPath(cup)
assert.equal(competition(live, cup).bracket[0].match_id, Number(final.split('/').pop()))
console.log('Passed registration extensions, blocked entrant checks, admin withdrawal, follows, schedule and bracket')

await checkEvents(live.revision, () => alpha.post(game + '/report', { score_a: 2, score_b: 1 }))
await alpha.post(game + '/approve', null, 403)
await bravo.post(game + '/dispute')
const evidence = 'Scoreboard ' + run
await player.post(game + '/comments', upload({ body: evidence }, 'attachment'))
await guest.get(game + '/comments', 403)
const [comment] = (await host.get(game + '/comments')).comments
assert.equal(comment.body, evidence)
assert.equal(comment.author, player.name)
assert.deepEqual(await bravo.get(comment.attachment_url), png)
await guest.get(comment.attachment_url, 403)
await bravo.post(game + '/comments', upload({ body: 'Replay ' + run }, 'attachment'))
assert.equal((await alpha.get(game + '/comments')).comments.length, 2)
const disputed = await catalog()
assert.ok(disputed.standings[league].every(row => row.played === 0 && row.points === 0))
await checkEvents(disputed.revision, () => host.post(game + '/resolve', { score_a: 1, score_b: 2 }))
const resolved = await catalog()
assert.equal(competition(resolved, league).status, 'finished')
assert.deepEqual(resolved.standings[league].map(row => [row.team_id, row.played, row.points]), [[b, 1, 5], [a, 1, 1]])
assert.deepEqual([team(resolved, a).losses, team(resolved, b).wins], [1, 1])

await alpha.post(final + '/report', { score_a: 3, score_b: 1 })
await bravo.post(final + '/approve')
const finished = await catalog()
assert.equal(competition(finished, cup).status, 'finished')
assert.deepEqual(finished.standings[league], resolved.standings[league])
for (const id of [a, b]) assert.deepEqual([team(finished, id).wins, team(finished, id).losses], [1, 1])
console.log('Passed live updates, dispute, private evidence, resolution, confirmation, standings and team records')

const teamAdmin = '/api/admin/teams/' + b
await admin.patch(teamAdmin, { is_blocked: true })
assert.equal(team(await catalog(), b).is_blocked, true)
await admin.patch(teamAdmin, { is_blocked: false })
assert.equal(team(await catalog(), b).is_blocked, false)
const userAdmin = '/api/admin/users/' + guest.id
await admin.patch(userAdmin, { is_blocked: true })
await guest.get('/api/user', 401)
await admin.patch(userAdmin, { is_blocked: false })
await guest.get('/sanctum/csrf-cookie', 204)
assert.equal((await guest.post('/api/login', { email: guest.email, password }, 200)).user.id, guest.id)
const { logs } = await admin.get('/api/admin')
assert.ok(logs.some(log => log.user_id === admin.id && log.action === 'PATCH ' + userAdmin))
assert.ok(logs.some(log => log.user_id === host.id && log.action === 'POST ' + game + '/resolve'))
assert.ok(!JSON.stringify(logs).includes(password))
console.log('Passed account and team blocks, restoration and action logs. All checks passed.', { league, cup })
