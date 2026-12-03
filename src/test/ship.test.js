import { execFileSync, spawnSync } from 'node:child_process'
import { chmodSync, existsSync, mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join, resolve } from 'node:path'
import process from 'node:process'
import { afterEach, beforeEach, describe, expect, it } from 'vitest'

// Runs the real script against a throwaway repository. GitHub, npm, the browser and the server are fakes that
// write down how they were called: "open" (the pull request page) merges the branch, as Wilgen would.
const script = resolve('scripts/ship.sh')
const green = JSON.stringify({ check_runs: [{ status: 'completed', conclusion: 'success' }, { status: 'completed', conclusion: 'success' }] })
const red = JSON.stringify({ check_runs: [{ status: 'completed', conclusion: 'success' }, { status: 'completed', conclusion: 'failure' }] })

let box, work, env
const git = (...args) => execFileSync('git', args, { cwd: work, env, encoding: 'utf8' }).trim()
const calls = () => (existsSync(join(box, 'calls')) ? readFileSync(join(box, 'calls'), 'utf8') : '')
const fake = (name, body) => {
  writeFileSync(join(box, 'bin', name), `#!/usr/bin/env bash\necho "${name} $*" >> "${box}/calls"\n${body}\n`)
  chmodSync(join(box, 'bin', name), 0o755)
}
const ship = (message, answer = 'y') => {
  const run = spawnSync('bash', [script, ...(message ? [message] : [])], { cwd: work, env, input: `${answer}\n`, encoding: 'utf8', timeout: 20_000 })
  return { status: run.status, text: run.stdout + run.stderr }
}

beforeEach(() => {
  box = mkdtempSync(join(tmpdir(), 'ayos-ship-'))
  work = join(box, 'work')
  mkdirSync(join(box, 'bin'))
  env = {
    ...process.env, PATH: `${join(box, 'bin')}:${process.env.PATH}`, SHIP_POLL_SECONDS: '0', SHIP_REPO: 'itswilgen/AYOS',
    GIT_CONFIG_GLOBAL: '/dev/null', GIT_AUTHOR_NAME: 'Test', GIT_AUTHOR_EMAIL: 'test@example.com', GIT_COMMITTER_NAME: 'Test', GIT_COMMITTER_EMAIL: 'test@example.com',
  }
  execFileSync('git', ['init', '-q', '--bare', '-b', 'main', join(box, 'origin.git')], { env })
  execFileSync('git', ['clone', '-q', join(box, 'origin.git'), work], { env, stdio: 'ignore' })
  git('checkout', '-q', '-B', 'main')
  writeFileSync(join(work, 'page.txt'), 'old\n')
  git('add', '-A')
  git('commit', '-qm', 'Start')
  git('push', '-q', '-u', 'origin', 'main')

  fake('npm', '')
  fake('ssh', 'echo "AYOS is up at https://ayosofficial.com"')
  fake('curl', `echo '${green}'`)
  fake('open', `branch=$(echo "$1" | sed -E 's#.*main\\.\\.\\.([^?]+).*#\\1#')
git clone -q "${box}/origin.git" "${box}/github" && cd "${box}/github" && git merge -q --no-ff -m "Merge pull request" "origin/$branch" && git push -q origin main`)
})
afterEach(() => rmSync(box, { recursive: true, force: true }))

describe('npm run ship', { timeout: 30_000 }, () => {
  it('checks, commits, pushes, waits for the merge and green CI, then deploys', () => {
    writeFileSync(join(work, 'page.txt'), 'new\n')

    const run = ship('Fix the cookie popup')

    expect(run.text).toContain('AYOS is up at https://ayosofficial.com')
    expect(run.status).toBe(0)
    expect(git('log', '-1', '--format=%s')).toBe('Fix the cookie popup')
    expect(git('branch', '--show-current')).toBe('ship/fix-the-cookie-popup')
    const order = ['npm run typecheck', 'npm run lint', 'npm test', 'npm run build', 'open https://github.com/itswilgen/AYOS/compare/main...ship/fix-the-cookie-popup?expand=1', 'curl ', 'ssh ']
    expect(order.map((call) => calls().indexOf(call))).toEqual([...order.map((call) => calls().indexOf(call))].sort((a, b) => a - b))
    expect(calls()).toMatch(/ssh .*ayos-vps .*deploy\/deploy\.sh/)
    order.forEach((call) => expect(calls()).toContain(call))
  })

  it('does nothing when the answer is no', () => {
    writeFileSync(join(work, 'page.txt'), 'new\n')

    expect(ship('Fix it', 'n').status).not.toBe(0)

    expect(calls()).toBe('')
    expect(git('log', '-1', '--format=%s')).toBe('Start')
  })

  it('stops before committing when a check fails', () => {
    fake('npm', '[ "$1" != test ]')
    writeFileSync(join(work, 'page.txt'), 'new\n')

    expect(ship('Fix it').status).not.toBe(0)

    expect(git('log', '-1', '--format=%s')).toBe('Start')
    expect(calls()).not.toMatch(/^(open|ssh) /m)
  })

  it('never deploys when CI is red', () => {
    fake('curl', `echo '${red}'`)
    writeFileSync(join(work, 'page.txt'), 'new\n')

    const run = ship('Fix it')

    expect(run.status).not.toBe(0)
    expect(run.text).toContain('CI failed')
    expect(calls()).not.toMatch(/^ssh /m)
  })

  // The repository is public, so a pushed secret is a leaked secret. (Split up, so this file isn't a match itself.)
  it.each([
    ['a settings file', '.env.production', 'A=1'],
    ['a Resend key', 'notes.txt', `MAIL_PASSWORD=${'re_'}${'a1B2c3D4'.repeat(4)}`],
    ['a private key', 'notes.txt', `-----BEGIN OPENSSH ${'PRIVATE KEY'}-----`],
  ])('refuses to commit %s', (_, file, content) => {
    writeFileSync(join(work, file), `${content}\n`)

    const run = ship('Add notes')

    expect(run.status).not.toBe(0)
    expect(run.text).toContain('secret')
    expect(git('log', '-1', '--format=%s')).toBe('Start')
    expect(calls()).not.toMatch(/^(open|ssh) /m)
  })

  it('asks for a message when there is something to commit', () => {
    writeFileSync(join(work, 'page.txt'), 'new\n')

    const run = ship()

    expect(run.status).not.toBe(0)
    expect(run.text).toContain('npm run ship -- "')
  })

  it('run again after the merge, it only deploys', () => {
    const run = ship()

    expect(run.status).toBe(0)
    expect(calls()).toMatch(/^ssh /m)
    expect(calls()).not.toMatch(/^(npm|open) /m)
  })
})
