import { createHash } from 'node:crypto'
import { readFileSync } from 'node:fs'
import { expect, it } from 'vitest'

const caddyfile = readFileSync('deploy/Caddyfile', 'utf8')

// The device list, "sign out other devices" and the sign-out after a password reset all work on the database's
// sessions table. With sessions in Redis they looked fine in tests and did nothing on the live site.
it.each(['compose.prod.yaml', 'compose.yaml'])('%s keeps sign-in sessions in the database', (file) => {
  expect(readFileSync(file, 'utf8')).toMatch(/^\s+SESSION_DRIVER: database$/m)
})

// The browser only runs scripts the policy allows, and the offline page has one script inside the page itself.
it('the content security policy allows exactly the offline page’s own script', () => {
  const script = readFileSync('public/offline.html', 'utf8').match(/<script>([\s\S]*?)<\/script>/)[1]
  const hash = createHash('sha256').update(script).digest('base64')

  expect(caddyfile).toContain(`'sha256-${hash}'`)
  const scripts = caddyfile.match(/script-src ([^;]+);/)[1]
  expect(scripts).not.toContain('unsafe-inline')
  expect(scripts).not.toContain('unsafe-eval')
})
