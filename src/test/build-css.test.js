import { execFileSync } from 'node:child_process'
import { mkdtempSync, readdirSync, readFileSync, rmSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import process from 'node:process'
import { expect, it } from 'vitest'

// Vite's default target rewrites `@media (max-width: 600px)` as `(width<=600px)`. Safari before 16.4 (an
// iPhone 7 stops at iOS 15) ignores that, so every phone and tablet layout was lost there.
it('ships screen-size rules that older phones understand', () => {
  const folder = mkdtempSync(join(tmpdir(), 'ayos-build-'))
  try {
    execFileSync(process.execPath, ['node_modules/vite/bin/vite.js', 'build', '--outDir', folder, '--emptyOutDir', '--logLevel', 'error'], {
      env: { ...process.env, NODE_ENV: 'production' },
    })
    const assets = join(folder, 'assets')
    const css = readdirSync(assets).filter((name) => name.endsWith('.css')).map((name) => readFileSync(join(assets, name), 'utf8')).join('\n')

    expect(css).toMatch(/@media[^{]*\(max-width:/)
    expect(css.match(/@media[^{]*\((?:width|height)\s*[<>]/g)).toBeNull()
  } finally {
    rmSync(folder, { recursive: true, force: true })
  }
}, 60_000)
